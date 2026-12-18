<?php

/* Status page - the page clients see, also as a preview. $status_preview says why only you see it, or '' */

require_once __DIR__ . '/status.php';

$all = statusAll();
$company = billingCompany();
$intro = (string) (mysqli_fetch_row(mysqli_query($mysqli, 'SELECT settings_intro FROM mod_status_page__settings WHERE settings_id = 1'))[0] ?? '');
$worst = statusNow($all['events']);
$e = fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$when = fn(int $at) => date('j M, H:i', $at);
$of = fn(string ...$states) => array_filter($all['events'], fn($event) => in_array($event['state'], $states, true));
$names = fn(array $event) => implode(', ', array_map(fn($id) => $all['services'][$id]['service_name'], $event['services']));
$show = function (array $event) use ($e, $when, $names): void { ?>
    <article class="event level-<?= $event['level'] ?> <?= $event['state'] ?>">
        <h3><?= $e($event['title']) ?></h3>
        <p class="about"><span class="tag"><?= $event['state'] === 'over' ? ($event['level'] ? 'Solved' : 'Done') : STATUS_LEVELS[$event['level']] ?></span>
            <?= $e($names($event)) ?><?= $names($event) !== '' ? ' · ' : '' ?><?= $when($event['from']) ?><?= $event['until'] ? ' until ' . $when($event['until']) : '' ?></p>
        <?php if ($event['updates']) { ?><ol><?php foreach ($event['updates'] as $update) { ?><li><time><?= $when($update['at']) ?></time> <?= nl2br($e($update['text'])) ?></li><?php } ?></ol><?php } ?>
    </article>
<?php };
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; frame-ancestors 'self'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta http-equiv="refresh" content="60">
    <title><?= $worst === null ? 'All working' : STATUS_LEVELS[$worst] ?> - <?= $e($company['company_name'] ?? '') ?></title>
    <link rel="stylesheet" href="/guest/custom/status-page/status.css">
</head>
<body>
<?php if ($status_preview !== '') { ?><p class="preview"><?= $e($status_preview) ?></p><?php } ?>
<main>
    <header>
        <?php if (!empty($company['logo_url'])) { ?><img src="<?= $e($company['logo_url']) ?>" alt="<?= $e($company['company_name']) ?>"><?php } else { ?><strong><?= $e($company['company_name'] ?? '') ?></strong><?php } ?>
        <span>Status</span>
    </header>
    <div class="banner <?= $worst === null ? 'fine' : "level-$worst" ?>">
        <h1><?= $worst === null ? 'Everything is working' : ($worst === 0 ? 'Planned work going on' : 'We know about a problem') ?></h1>
        <?php if ($intro !== '' && $worst === null) { ?><p><?= $e($intro) ?></p><?php } ?>
    </div>

    <?php if ($now = $of('now')) { ?><section><h2>Right now</h2><?php array_map($show, $now); ?></section><?php } ?>
    <?php if ($planned = array_reverse($of('planned'))) { ?><section><h2>Coming up</h2><?php array_map($show, $planned); ?></section><?php } ?>

    <?php if ($all['services']) { ?>
    <section>
        <h2>Services</h2>
        <ul class="services">
            <?php foreach ($all['services'] as $id => $service) { $level = statusNow($all['events'], $id); $history = statusHistory($all['events'], $id); $bad = count(array_filter($history)); ?>
            <li>
                <div class="name"><strong><?= $e($service['service_name']) ?></strong> <?php if ($service['service_note'] !== '') { ?><small><?= $e($service['service_note']) ?></small><?php } ?>
                    <span class="state <?= $level === null ? 'fine' : "level-$level" ?>"><?= $level === null ? 'Working' : STATUS_LEVELS[$level] ?></span></div>
                <svg viewBox="0 0 <?= STATUS_DAYS * 5 - 2 ?> 24" preserveAspectRatio="none" role="img" aria-label="Last <?= STATUS_DAYS ?> days: <?= $bad ? "problems on $bad " . ($bad === 1 ? 'day' : 'days') : 'no problems' ?>">
                    <?php $x = 0; foreach ($history as $day => $was) { ?><rect x="<?= $x ?>" width="3" height="24" rx="1" class="<?= $was === null ? ($day < substr($service['service_created_at'], 0, 10) ? 'none' : 'fine') : "level-$was" ?>"><title><?= date('j M', strtotime($day)) ?>: <?= $was === null ? 'no problems' : STATUS_LEVELS[$was] ?></title></rect><?php $x += 5; } ?>
                </svg>
            </li>
            <?php } ?>
        </ul>
        <p class="scale"><span><?= STATUS_DAYS ?> days ago</span><span>Today</span></p>
    </section>
    <?php } else { ?><p class="nothing">Nothing to show yet.</p><?php } ?>

    <?php if ($over = array_slice(array_filter($of('over'), fn($event) => $event['until'] > strtotime('-14 days')), 0, 10)) { ?><section><h2>The last two weeks</h2><?php array_map($show, $over); ?></section><?php } ?>
    <footer>Checked <?= date('j M Y, H:i T') ?>. This page refreshes every minute.</footer>
</main>
</body>
</html>
