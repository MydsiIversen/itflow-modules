<?php

/*
 * Wallboard - open tickets on a big screen
 * The page itself; board.php is the part that is fetched again every 30 seconds.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex">
    <title><?= escapeHtml($session_company_name) ?> - Wallboard</title>
    <?= faviconHtml() ?>
    <link rel="stylesheet" href="<?= staticFileUrl('/agent/custom/wallboard/wallboard.css') ?>">
</head>
<body>
    <header>
        <h1><?= escapeHtml($session_company_name) ?></h1>
        <p id="state" role="status"></p>
        <button type="button" id="full">Full screen</button>
        <time id="clock"></time>
    </header>
    <main id="board"><?php require __DIR__ . '/board.php'; ?></main>
    <script src="<?= staticFileUrl('/agent/custom/wallboard/wallboard.js') ?>"></script>
</body>
</html>
