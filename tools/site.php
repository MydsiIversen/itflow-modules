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
        '{{base}}' => $base, '{{repo}}' => REPO, '{{body}}' => $body]);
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

/** One module on the front page, or among the others of its category. */
function card(string $slug, array $info, string $folder, string $base): string
{
    $words = e(mb_strtolower(implode(' ', [$info['name'], $info['summary'], $info['description'], ...array_column($info['features'] ?? [], 'title')])));
    return "        <li class=\"card\" id=\"$slug\" data-words=\"$words\">"
        . (is_file("$folder/screenshot.png") ? "<img src=\"{$base}img/$slug.png\" alt=\"\" loading=\"lazy\">" : '')
        . "<h3><a href=\"$base$slug/\">" . e($info['name']) . '</a></h3><p>' . e($info['summary']) . "</p></li>\n";
}

/** The front page. $packages: slug => [info, package, folder], each info with its category. */
function frontPage(array $packages): string
{
    $by_category = array_fill_keys(array_keys(CATEGORIES), []);
    foreach ($packages as $slug => [$info]) {
        $by_category[$info['category']][] = $slug;
    }
    $by_category = array_filter($by_category);

    // The newest with something to show has the TV
    $newest = array_filter($packages, fn($package) => is_file("$package[2]/preview.mp4") || is_file("$package[2]/screenshot.png"));
    uasort($newest, fn($a, $b) => strcmp($b[0]['added'], $a[0]['added']));
    $slug = array_key_first($newest);
    $show = $slug === null ? '' : '      <div class="newest">' . preview($slug, $newest[$slug][0], $newest[$slug][2], '') . "<p>Newest: <a href=\"$slug/\">" . e($newest[$slug][0]['name']) . "</a></p></div>\n";

    $body = "  <header>\n    <div class=\"wide hero front\">\n      <div>\n        <h1>More for your ITFlow, one line away</h1>\n"
        . "        <p>Free modules for the ITFlow you host yourself. Try each one live, then paste one line to install it.</p>\n      </div>\n$show    </div>\n  </header>\n  <main class=\"wide\">\n";

    // Ways through a long list, once it is one
    $ways = '';
    if (count($packages) >= 8) {
        $ways .= '      <label class="search" hidden>Search <input type="search" id="search" placeholder="Like invoice, or TV" autocomplete="off"></label>' . "\n";
    }
    if (count($by_category) >= 2) {
        $ways .= '      <ul>' . implode('', array_map(fn($category) => "<li><a href=\"#$category\">" . e(CATEGORIES[$category][0]) . ' <span>' . count($by_category[$category]) . '</span></a></li>', array_keys($by_category))) . "</ul>\n";
    }
    $body .= $ways === '' ? '' : "    <nav class=\"ways\" aria-label=\"Modules\">\n$ways    </nav>\n";

    // Small categories share a row: each is as wide as it has modules, up to the four that fit
    $body .= "    <div class=\"categories\">\n";
    foreach ($by_category as $category => $slugs) {
        usort($slugs, fn($a, $b) => strcasecmp($packages[$a][0]['name'], $packages[$b][0]['name']));
        $body .= "    <section class=\"category\" id=\"$category\" style=\"--n: " . min(4, count($slugs)) . "\">\n      <h2>" . e(CATEGORIES[$category][0]) . "</h2>\n      <p>" . e(CATEGORIES[$category][1]) . "</p>\n      <ul class=\"cards\">\n"
            . implode('', array_map(fn($slug) => card($slug, $packages[$slug][0], $packages[$slug][2], ''), $slugs)) . "      </ul>\n    </section>\n";
    }
    // With only a few, the question takes the rest of their row
    $few = count($by_category) === 1 && count($packages) < 4;
    $ask = "    <aside" . ($few ? ' style="--n: ' . (4 - count($packages)) . '"' : '') . ">\n      <h2>What's missing in your ITFlow?</h2>\n      <p>Tell me, and it might be the next module. <a href=\"" . REPO . "/issues/new?title=Module%20request%3A%20\">Ask for a module</a></p>\n    </aside>\n";
    $body .= ($few ? $ask : '') . "    </div>\n    <p class=\"nothing\" hidden>Nothing like that here yet.</p>\n" . ($few ? '' : $ask)
        . file_get_contents(__DIR__ . '/know.html') . "  </main>";
    return layout('Modules for ITFlow', 'Free modules for the ITFlow you host yourself. Try each one live, then install it with one line.', "img/$slug.png", '', $body);
}

/** A module's own page. */
function modulePage(string $slug, array $packages): string
{
    [$info, $package, $folder] = $packages[$slug];
    $fix = $package['kind'] === 'fix';
    [$category] = CATEGORIES[$info['category']];
    $fits = $info['itflow_min'] . (empty($info['itflow_max']) ? ' or later' : ($info['itflow_max'] === $info['itflow_min'] ? '' : ' to ' . $info['itflow_max']));
    $demo = empty($info['demo']) ? '' : '<a class="button" href="' . e(DEMO . $info['demo']) . '">Open the demo</a> ';

    $body = "  <header>\n    <div class=\"wide\"><p class=\"back\"><a href=\"../\">All modules</a> / <a href=\"../#{$info['category']}\">" . e($category) . "</a></p></div>\n    <div class=\"wide hero\">\n      <div>\n"
        . '        <h1>' . e($info['name']) . "</h1>\n        <p>" . e($info['description']) . "</p>\n"
        . "        <p class=\"actions\">$demo<a href=\"#install\">Install it</a></p>\n"
        . ($demo === '' ? '' : "        <p class=\"small\">No sign-up. Made-up data, fresh every night.</p>\n")
        . "      </div>\n      " . preview($slug, $info, $folder, '../') . "\n    </div>\n  </header>\n  <main class=\"wide\">\n";

    if (!empty($info['features'])) {
        $body .= "    <ul class=\"features\">\n" . implode('', array_map(fn($feature) => '      <li><h3>' . e($feature['title']) . '</h3><p>' . e($feature['text']) . "</p></li>\n", $info['features'])) . "    </ul>\n";
    }

    $facts = ['Version' => e($info['version']), 'Needs' => 'ITFlow ' . e($fits), $fix ? 'What it does' : 'Adds' => e(adds($package)) . '.', 'Price' => 'Free, AGPL-3.0',
        'Source' => '<a href="' . REPO . '/tree/main/' . ($fix ? 'fixes' : 'modules') . "/$slug\">Read it on GitHub</a>"];
    $body .= "    <div class=\"columns\" id=\"install\">\n      <div>\n        <h2>Install it</h2>\n"
        . "        <p>On your server, in ITFlow's folder. First time? <a href=\"../#know\">Read this first</a>.</p>\n"
        . "        <div class=\"install\"><pre><code>curl -fsSL " . SITE . "modules.php | sudo -u www-data php -- install $slug</code></pre><button type=\"button\" class=\"copy\" hidden>Copy</button></div>\n"
        . (empty($info['steps']) ? '' : "        <h3>Then</h3>\n        <ol class=\"steps\">\n" . implode('', array_map(fn($step) => '          <li>' . e($step) . "</li>\n", $info['steps'])) . "        </ol>\n")
        . "      </div>\n      <dl class=\"facts\">\n" . implode('', array_map(fn($what, $fact) => "        <div><dt>$what</dt><dd>$fact</dd></div>\n", array_keys($facts), $facts)) . "      </dl>\n    </div>\n";

    foreach ($info['images'] ?? [] as $image) {
        $body .= "    <figure class=\"shot\"><a href=\"../img/$slug-{$image['file']}\"><img src=\"../img/$slug-{$image['file']}\" alt=\"See it larger\" loading=\"lazy\"></a><figcaption>" . e($image['caption']) . " Click it to see it larger.</figcaption></figure>\n";
    }
    if (!empty($info['questions'])) {
        $body .= "    <section class=\"know\">\n      <h2>Good to know</h2>\n      <dl>\n" . implode('', array_map(fn($question) => '        <div><dt>' . e($question['question']) . '</dt><dd>' . e($question['answer']) . "</dd></div>\n", $info['questions'])) . "      </dl>\n    </section>\n";
    }
    $body .= "    <div class=\"columns even\">\n      <section>\n        <h2>What's new</h2>\n        <dl class=\"changes\">\n"
        . implode('', array_map(fn($version, $change) => '          <div><dt>' . e($version) . '</dt><dd>' . e($change) . "</dd></div>\n", array_keys($info['changes']), $info['changes'])) . "        </dl>\n      </section>\n"
        . (empty($info['issue']) ? '' : "      <section class=\"comments\" data-issue=\"" . intval($info['issue']) . "\">\n        <h2>Requests and comments</h2>\n"
            . "        <p>Something you'd change? <a href=\"" . REPO . '/issues/' . intval($info['issue']) . "#new_comment_field\">Say so on GitHub</a></p>\n      </section>\n")
        . "    </div>\n";

    $others = array_filter(array_keys($packages), fn($other) => $other !== $slug && $packages[$other][0]['category'] === $info['category']);
    if ($others) {
        $body .= "    <section class=\"category\">\n      <h2>More for " . e(mb_strtolower($category)) . "</h2>\n      <ul class=\"cards\">\n" . implode('', array_map(fn($other) => card($other, $packages[$other][0], $packages[$other][2], '../'), array_slice($others, 0, 4))) . "      </ul>\n    </section>\n";
    }
    return layout("{$info['name']} for ITFlow", $info['description'], "img/$slug.png", '../', $body . '  </main>');
}
