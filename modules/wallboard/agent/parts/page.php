<?php

/*
 * Wallboard - the page around the board, for someone signed in and for a TV link.
 * $wallboard: as for board.php, with refresh (the address of the board on its own) and settings (the start page, '' on a TV)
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
<body data-refresh="<?= escapeHtml($wallboard['refresh']) ?>">
    <header>
        <h1><?= $wallboard_company ?></h1>
        <p id="state" role="status"></p>
        <?php if ($wallboard['settings'] !== '') { ?><a class="control" href="<?= escapeHtml($wallboard['settings']) ?>">Settings</a><?php } ?>
        <button type="button" class="control" id="full">Full screen</button>
        <time id="clock"></time>
    </header>
    <main id="board"><?php require __DIR__ . '/board.php'; ?></main>
    <div id="news" aria-hidden="true"></div>
    <script src="<?= staticFileUrl('/agent/custom/wallboard/wallboard.js') ?>"></script>
</body>
</html>
