<?php

/*
 * Wallboard - TV links: a link for each screen, which opens the board without signing in.
 * Admins only, as whoever has a link sees what it shows.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceAdminPermission();

const WALLBOARD_VIEWS = ['all' => 'Everything', 'numbers' => 'Numbers only', 'tickets' => 'Tickets only'];
const WALLBOARD_MOTION = ['off' => 'Off', 'calm' => 'Calm', 'lively' => 'Lively'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();

    $tv_id = intval($_POST['tv_id'] ?? 0);
    $row = $tv_id ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT tv_name FROM mod_wallboard__tvs WHERE tv_id = $tv_id")) : null;
    $tv_name = escapeSql(mb_substr(trim((string) ($_POST['tv_name'] ?? $row['tv_name'] ?? '')), 0, 100));
    $tv_view = isset(WALLBOARD_VIEWS[$_POST['tv_view'] ?? '']) ? $_POST['tv_view'] : 'all';
    $tv_motion = isset(WALLBOARD_MOTION[$_POST['tv_motion'] ?? '']) ? $_POST['tv_motion'] : 'calm';
    $tv_details = empty($_POST['tv_details']) ? 0 : 1;
    $what = (string) ($_POST['do'] ?? '');

    if ($what === 'add' && $tv_name !== '') {
        $tv_key = bin2hex(random_bytes(20));
        mysqli_query($mysqli, "INSERT INTO mod_wallboard__tvs SET tv_name = '$tv_name', tv_key = '$tv_key', tv_view = '$tv_view', tv_details = $tv_details, tv_motion = '$tv_motion'");
        logAudit('Wallboard', 'Create', "$session_name made the TV link $tv_name", 0, intval(mysqli_insert_id($mysqli)));
        flashAlert('TV link made. Open it on the TV.');
    } elseif ($what === 'save' && $row && $tv_name !== '') {
        mysqli_query($mysqli, "UPDATE mod_wallboard__tvs SET tv_name = '$tv_name', tv_view = '$tv_view', tv_details = $tv_details, tv_motion = '$tv_motion' WHERE tv_id = $tv_id");
        logAudit('Wallboard', 'Edit', "$session_name changed the TV link $tv_name", 0, $tv_id);
        flashAlert('Saved. The TV changes by itself within seconds.');
    } elseif ($what === 'remove' && $row) {
        mysqli_query($mysqli, "DELETE FROM mod_wallboard__tvs WHERE tv_id = $tv_id");
        logAudit('Wallboard', 'Delete', "$session_name switched off the TV link $tv_name", 0, $tv_id);
        flashAlert('The TV link is switched off.');
    } else {
        flashAlert('Give the TV a name.', 'error');
    }
    redirect('/agent/custom/wallboard/tvs.php');
}

// ITFlow's own pages are opened from agent/, and find their menu from there
chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

$tvs = mysqli_fetch_all(mysqli_query($mysqli, 'SELECT tv_id, tv_name, tv_key, tv_view, tv_details, tv_motion, tv_seen_at FROM mod_wallboard__tvs ORDER BY tv_name, tv_id'), MYSQLI_ASSOC);

/** The choices of one TV, for making it and for changing it. */
function wallboardTvFields(array $tv, string $id): void
{
    $name = escapeHtml($tv['tv_name']);
    ?>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="name-<?= $id ?>">Name</label>
            <input type="text" class="form-control" id="name-<?= $id ?>" name="tv_name" value="<?= $name ?>" maxlength="100" placeholder="Where it hangs, like Reception" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="view-<?= $id ?>">Shows</label>
            <select class="form-select" id="view-<?= $id ?>" name="tv_view">
                <?php foreach (WALLBOARD_VIEWS as $value => $label) { ?><option value="<?= $value ?>" <?= $tv['tv_view'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php } ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="motion-<?= $id ?>">Animations</label>
            <select class="form-select" id="motion-<?= $id ?>" name="tv_motion">
                <?php foreach (WALLBOARD_MOTION as $value => $label) { ?><option value="<?= $value ?>" <?= $tv['tv_motion'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php } ?>
            </select>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" id="details-<?= $id ?>" name="tv_details" value="1" <?= $tv['tv_details'] ? 'checked' : '' ?>>
                <label class="form-check-label" for="details-<?= $id ?>">Show client names and ticket subjects <span class="text-body-secondary">- leave it off where visitors can see the screen</span></label>
            </div>
        </div>
    </div>
    <?php
}

?>
<ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="/agent/custom/wallboard/">Wallboard</a></li>
    <li class="breadcrumb-item active">TV links</li>
</ol>

<div class="card card-dark">
    <div class="card-header py-3"><h3 class="card-title">New TV link</h3></div>
    <form method="post" action="/agent/custom/wallboard/tvs.php" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <div class="card-body">
            <p>A link opens the wallboard on a TV without signing in. Anyone who has it sees what it shows, for every client, until you switch it off here.</p>
            <?php wallboardTvFields(['tv_name' => '', 'tv_view' => 'all', 'tv_details' => 0, 'tv_motion' => 'calm'], 'new'); ?>
        </div>
        <div class="card-footer"><button type="submit" class="btn btn-primary" name="do" value="add">Make the link</button></div>
    </form>
</div>

<?php foreach ($tvs as $tv) {
    $tv_id = intval($tv['tv_id']);
    $name = escapeHtml($tv['tv_name']);
    $link = escapeHtml("https://$config_base_url/guest/custom/wallboard/?key={$tv['tv_key']}");
    $seen = $tv['tv_seen_at'] ? (strtotime($tv['tv_seen_at']) > time() - 120 ? 'On now' : 'Last on ' . escapeHtml(timeAgo($tv['tv_seen_at']))) : 'Not opened yet'; ?>
    <div class="card card-dark mt-3">
        <div class="card-header py-3"><h3 class="card-title"><?= $name ?></h3> <span class="float-end"><?= $seen ?></span></div>
        <form method="post" action="/agent/custom/wallboard/tvs.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="tv_id" value="<?= $tv_id ?>">
            <div class="card-body">
                <label class="form-label" for="link-<?= $tv_id ?>">Link</label>
                <div class="input-group mb-3">
                    <input type="text" class="form-control font-monospace" id="link-<?= $tv_id ?>" value="<?= $link ?>" readonly onfocus="this.select()">
                    <a class="btn btn-outline-secondary" href="<?= $link ?>" target="_blank" rel="noopener">Open</a>
                </div>
                <?php wallboardTvFields($tv, (string) $tv_id); ?>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary" name="do" value="save">Save</button>
                <button type="submit" class="btn btn-outline-danger float-end" name="do" value="remove" formnovalidate>Switch off</button>
            </div>
        </form>
    </div>
<?php } ?>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
