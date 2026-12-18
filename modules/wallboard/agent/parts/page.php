<?php

/*
 * Wallboard - the page around the board, for someone signed in and for a TV link.
 * $wallboard: view, details, scope, motion ('' lets the viewer choose), refresh (address of the board), admin
 */

isset($wallboard) || exit;

header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store');
$wallboard_company = escapeHtml(mysqli_fetch_row(mysqli_query($mysqli, 'SELECT company_name FROM companies WHERE company_id = 1'))[0] ?? '');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex">
    <title><?= $wallboard_company ?> - Wallboard</title>
    <?= faviconHtml() ?>
    <link rel="stylesheet" href="<?= staticFileUrl('/agent/custom/wallboard/wallboard.css') ?>">
</head>
<body data-refresh="<?= escapeHtml($wallboard['refresh']) ?>" data-motion="<?= escapeHtml($wallboard['motion']) ?>">
    <header>
        <h1><?= $wallboard_company ?></h1>
        <p id="state" role="status"></p>
        <?php if ($wallboard['motion'] === '') { ?>
            <label class="control">Animations
                <select id="motion"><option value="off">Off</option><option value="calm">Calm</option><option value="lively">Lively</option></select>
            </label>
            <?php if ($wallboard['admin']) { ?><a class="control" href="tvs.php">TV links</a><?php } ?>
        <?php } ?>
        <button type="button" class="control" id="full">Full screen</button>
        <time id="clock"></time>
    </header>
    <main id="board"><?php require __DIR__ . '/board.php'; ?></main>
    <div id="news" aria-hidden="true"></div>
    <script src="<?= staticFileUrl('/agent/custom/wallboard/wallboard.js') ?>"></script>
</body>
</html>
