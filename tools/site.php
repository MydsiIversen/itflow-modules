<?php

/*
 * The site: a front page with every module by category, and a page for each. Used by build.php.
 */

const SITE = 'https://mydsiiversen.github.io/itflow-modules/';
const DEMO = 'https://itflow-demo.fjordflow.net/see/?to=';
const REPO = 'https://github.com/MydsiIversen/itflow-modules';

/** In the order of the front page, after ITFlow's own menu. A category without modules isn't shown. */
const CATEGORIES = [
    'support' => ['Support', 'Tickets, projects and the service desk.'],
    'clients' => ['Clients', 'Contacts, assets, networks and passwords.'],
    'billing' => ['Billing', 'Quotes, invoices and contracts.'],
    'portal' => ['Client portal', 'What your clients see.'],
    'reports' => ['Reports', 'The work and the money, in numbers.'],
    'integrations' => ['Integrations', 'ITFlow and your other tools.'],
    'admin' => ['Admin', 'Users, security and upkeep.'],
    'fixes' => ['Fixes', 'Small repairs to ITFlow itself.'],
];

function e($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

/** A page in the layout. $base leads from it back to the front page's folder. */
function layout(string $title, string $description, string $picture, string $base, string $body): string
{
    return strtr(file_get_contents(__DIR__ . '/layout.html'), ['{{title}}' => e($title), '{{description}}' => e($description), '{{picture}}' => e(SITE . $picture),
        '{{base}}' => $base, '{{icon}}' => basename($picture, '.png'), '{{repo}}' => REPO, '{{body}}' => $body]);
}

/** What a package puts into an ITFlow, read from the package itself. */
function adds(array $package): string
{
    $many = fn(int $count, string $one) => ([1 => 'one', 'two', 'three', 'four', 'five', 'six'][$count] ?? $count) . " $one" . ($count === 1 ? '' : 's');
    if ($package['kind'] === 'fix') {
        preg_match_all('#^\+\+\+ b/#m', base64_decode($package['patch']), $m);
        return 'Changes ' . $many(count($m[0]), 'file') . ' of ITFlow itself';
    }
    preg_match_all('/CREATE TABLE IF NOT EXISTS `?(\w+)/', implode("\n", array_merge([], ...array_values((array) $package['sql']))), $m);
    $parts = array_filter([$package['links'] ? $many(count($package['links']), 'menu item') : '', $m[1] ? $many(count(array_unique($m[1])), 'table') . ' of its own' : '']);
    return ($parts ? ucfirst(implode(' and ', $parts)) . ". ITFlow's" : "ITFlow's") . ' own files stay untouched';
}

/** A module at work, in a TV: its recording, or its picture while there is none. */
function preview(string $slug, array $info, string $folder, string $base): string
{
    $alt = e($info['screenshot_alt'] ?? $info['name']);
    if (is_file("$folder/preview.mp4")) {
        return "<figure class=\"tv\"><video src=\"{$base}img/$slug.mp4\" poster=\"{$base}img/$slug.jpg\" autoplay muted loop playsinline aria-label=\"$alt\"></video><button type=\"button\" class=\"pause\">Pause</button></figure>";
    }
    return is_file("$folder/screenshot.png") ? "<figure class=\"tv\"><img src=\"{$base}img/$slug.png\" alt=\"$alt\"></figure>" : '';
}

/** When a module last changed: the date of its current version. */
function updated(array $info): string
{
    return $info['changes'][$info['version']]['date'];
}

function day(string $date): string
{
    return '<time datetime="' . $date . '">' . date('j M Y', strtotime($date)) . '</time>';
}

/** A number that GitHub keeps, filled in by page.js: downloads, likes or comments. */
function githubNumber(string $what, string $slug, string $one, string $many): string
{
    return "<span class=\"stat\" data-stat=\"$what\" data-of=\"$slug\" data-one=\"$one\" data-many=\"$many\" hidden></span>";
}

/** A line in the list. */
function row(string $slug, array $info, string $base): string
{
    $words = e(mb_strtolower(implode(' ', [$info['name'], $info['summary'], $info['description'], CATEGORIES[$info['category']][0], ...array_column($info['features'] ?? [], 'title')])));
    return "        <li class=\"row\" id=\"$slug\" data-category=\"{$info['category']}\" data-words=\"$words\" data-name=\"" . e(mb_strtolower($info['name'])) . '" data-updated="' . updated($info) . "\" data-added=\"{$info['added']}\" data-issue=\"" . intval($info['issue'] ?? 0) . "\">\n"
        . "          <img src=\"{$base}img/$slug.svg\" alt=\"\" width=\"56\" height=\"56\">\n"
        . "          <div><h3><a href=\"$base$slug/\">" . e($info['name']) . '</a> <span class="version">' . e($info['version']) . "</span></h3>\n"
        . '            <p>' . e($info['summary']) . "</p>\n"
        . '            <p class="by">Mads Iversen, ' . day($info['added']) . ', ' . e(CATEGORIES[$info['category']][0]) . "</p></div>\n"
        . '          <div class="numbers">' . githubNumber('downloads', $slug, 'download', 'downloads') . githubNumber('likes', $slug, 'like', 'likes') . '<span>Updated ' . day(updated($info)) . "</span></div>\n        </li>\n";
}

/** The front page: the list, the categories beside it. $packages: slug => [info, package, folder]. */
function frontPage(array $packages): string
{
    uasort($packages, fn($a, $b) => strcmp(updated($b[0]), updated($a[0])) ?: strcasecmp($a[0]['name'], $b[0]['name']));
    $count = array_count_values(array_map(fn($package) => $package[0]['category'], $packages));
    $categories = '<li><a href="#all" class="on">All modules <span>' . count($packages) . '</span></a></li>';
    foreach (CATEGORIES as $category => [$name, $about]) {
        $here = $count[$category] ?? 0;
        $categories .= $here ? "<li><a href=\"#$category\" title=\"" . e($about) . '">' . e($name) . " <span>$here</span></a></li>" : '<li><span class="empty" title="' . e($about) . '">' . e($name) . ' <span>0</span></span></li>';
    }
    $body = "  <header>\n    <div class=\"wide top\">\n      <div>\n        <h1>Modules for ITFlow</h1>\n"
        . "        <p>Free add-ons for the ITFlow you host yourself. Try them live, install them with one line.</p>\n      </div>\n"
        . "      <label class=\"search\" hidden><span>Search</span> <input type=\"search\" id=\"search\" placeholder=\"Search modules\" autocomplete=\"off\"></label>\n    </div>\n  </header>\n"
        . "  <main class=\"wide sides\">\n    <nav class=\"side\" aria-label=\"Categories\">\n      <h2>Categories</h2>\n      <ul class=\"categories\">$categories</ul>\n"
        . "      <h2>Missing something?</h2>\n      <p><a href=\"" . REPO . "/issues/new?title=Module%20request%3A%20\">Ask for a module</a></p>\n      <h2>New here?</h2>\n      <p><a href=\"#know\">Before you install</a></p>\n    </nav>\n"
        . "    <div>\n      <div class=\"tabs\" id=\"sort\" hidden>"
        . implode('', array_map(fn($by, $name) => "<button type=\"button\" data-by=\"$by\">$name</button>", ['updated', 'added', 'downloads', 'likes', 'name'], ['Last updated', 'Newest', 'Most downloaded', 'Most liked', 'A to Z'])) . "</div>\n"
        . "      <ul class=\"list\" id=\"list\">\n" . implode('', array_map(fn($slug) => row($slug, $packages[$slug][0], ''), array_keys($packages))) . "      </ul>\n"
        . "      <p class=\"nothing\" hidden>Nothing like that here yet. <a href=\"" . REPO . "/issues/new?title=Module%20request%3A%20\">Ask for it</a>.</p>\n"
        . file_get_contents(__DIR__ . '/know.html') . "    </div>\n  </main>";
    return layout('Modules for ITFlow', 'Free add-ons for the ITFlow you host yourself. Try them live, install them with one line.', 'img/' . array_key_first($packages) . '.png', '', $body);
}

/** A module's own page: what it is, its updates and what people say, with the facts beside it. */
function modulePage(string $slug, array $packages): string
{
    [$info, $package, $folder] = $packages[$slug];
    $fix = $package['kind'] === 'fix';
    [$category] = CATEGORIES[$info['category']];
    $fits = $info['itflow_min'] . (empty($info['itflow_max']) ? ' or later' : ($info['itflow_max'] === $info['itflow_min'] ? '' : ' to ' . $info['itflow_max']));
    $thread = empty($info['issue']) ? '' : REPO . '/issues/' . intval($info['issue']);
    $demo = empty($info['demo']) ? '' : '<a class="button" href="' . e(DEMO . $info['demo']) . '">Open the demo</a>';

    $body = "  <header>\n    <div class=\"wide\"><p class=\"back\"><a href=\"../\">All modules</a> / <a href=\"../#{$info['category']}\">" . e($category) . "</a></p></div>\n"
        . "    <div class=\"wide title\">\n      <img src=\"../img/$slug.svg\" alt=\"\" width=\"72\" height=\"72\">\n"
        . '      <div><h1>' . e($info['name']) . ' <span class="version">' . e($info['version']) . "</span></h1>\n        <p>" . e($info['summary']) . "</p></div>\n      $demo\n    </div>\n  </header>\n"
        . "  <main class=\"wide\">\n    <nav class=\"tabs\" id=\"tabs\"><a href=\"#overview\">Overview</a><a href=\"#updates\">Updates <span>" . count($info['changes']) . '</span></a>'
        . ($thread === '' ? '' : '<a href="#discussion">Discussion ' . "<span data-stat=\"comments\" data-of=\"$slug\"></span></a>") . "</nav>\n    <div class=\"sides turned\">\n      <div>\n";

    // ---------- overview ----------
    $body .= "        <section id=\"overview\" class=\"tab\">\n          <h2 id=\"install\">Install</h2>\n"
        . "          <div class=\"install\"><pre><code>curl -fsSL " . SITE . "modules.php | sudo -u www-data php -- install $slug</code></pre><button type=\"button\" class=\"copy\" hidden>Copy</button></div>\n"
        . "          <p class=\"small\">On your server, in ITFlow's folder. First time? <a href=\"../#know\">Read this first</a>.</p>\n"
        . '          <p class="lead">' . e($info['description']) . "</p>\n          " . preview($slug, $info, $folder, '../') . "\n";
    if (!empty($info['features'])) {
        $body .= "          <ul class=\"features\">\n" . implode('', array_map(fn($feature) => '            <li><h3>' . e($feature['title']) . '</h3><p>' . e($feature['text']) . "</p></li>\n", $info['features'])) . "          </ul>\n";
    }
    foreach ($info['images'] ?? [] as $image) {
        $body .= "          <figure class=\"shot\"><a href=\"../img/$slug-{$image['file']}\"><img src=\"../img/$slug-{$image['file']}\" alt=\"See it larger\" loading=\"lazy\"></a><figcaption>" . e($image['caption']) . " Click it to see it larger.</figcaption></figure>\n";
    }
    if (!empty($info['steps'])) {
        $body .= "          <h2>Once it's installed</h2>\n          <ol class=\"steps\">\n" . implode('', array_map(fn($step) => '            <li>' . e($step) . "</li>\n", $info['steps'])) . "          </ol>\n";
    }
    if (!empty($info['questions'])) {
        $body .= "          <h2>Good to know</h2>\n          <dl class=\"questions\">\n" . implode('', array_map(fn($question) => '            <div><dt>' . e($question['question']) . '</dt><dd>' . e($question['answer']) . "</dd></div>\n", $info['questions'])) . "          </dl>\n";
    }
    $body .= "        </section>\n";

    // ---------- updates ----------
    $body .= "        <section id=\"updates\" class=\"tab\">\n          <h2>Updates</h2>\n          <ul class=\"changes\">\n"
        . implode('', array_map(fn($version, $change) => '            <li><h3>' . e($version) . ' <span>' . day($change['date']) . '</span></h3><p>' . e($change['text']) . "</p></li>\n", array_keys($info['changes']), $info['changes']))
        . "          </ul>\n          <p>To get the newest: <code>sudo -u www-data php scripts/custom/modules.php update</code></p>\n        </section>\n";

    // ---------- discussion ----------
    if ($thread !== '') {
        $body .= "        <section id=\"discussion\" class=\"tab comments\" data-issue=\"" . intval($info['issue']) . "\">\n          <h2>Discussion</h2>\n"
            . "          <p>Want something changed, or found a problem? Write it on GitHub and it shows up here. A thumbs up on the first post there counts as a like.</p>\n"
            . "          <p><a class=\"button\" href=\"$thread#new_comment_field\">Write something</a></p>\n        </section>\n";
    }

    $facts = ['Author' => '<a href="https://github.com/MydsiIversen">Mads Iversen</a>', 'Downloads' => "<span data-stat=\"downloads\" data-of=\"$slug\">Not counted yet</span>", 'Likes' => $thread === '' ? '' : "<a href=\"$thread\" data-stat=\"likes\" data-of=\"$slug\">Be the first</a>",
        'First release' => day($info['added']), 'Last update' => day(updated($info)), 'Category' => "<a href=\"../#{$info['category']}\">" . e($category) . '</a>', 'Needs' => 'ITFlow ' . e($fits),
        $fix ? 'What it does' : 'Adds' => e(adds($package)) . '.', 'Price' => 'Free, AGPL-3.0', 'Source' => '<a href="' . REPO . '/tree/main/' . ($fix ? 'fixes' : 'modules') . "/$slug\">On GitHub</a>"];
    $facts = array_filter($facts);
    $body .= "      </div>\n      <aside>\n        <h2>Information</h2>\n        <dl class=\"facts\">" . implode('', array_map(fn($what, $fact) => "<div><dt>$what</dt><dd>$fact</dd></div>", array_keys($facts), $facts)) . "</dl>\n";
    $others = array_slice(array_filter(array_keys($packages), fn($other) => $other !== $slug && $packages[$other][0]['category'] === $info['category']), 0, 5);
    if ($others) {
        $body .= '        <h2>More in ' . e(mb_strtolower($category)) . "</h2>\n        <ul class=\"more\">" . implode('', array_map(fn($other) => "<li><img src=\"../img/$other.svg\" alt=\"\" width=\"32\" height=\"32\"><a href=\"../$other/\">" . e($packages[$other][0]['name']) . '</a></li>', $others)) . "</ul>\n";
    }
    return layout("{$info['name']} for ITFlow", $info['description'], "img/$slug.png", '../', $body . "      </aside>\n    </div>\n  </main>");
}
