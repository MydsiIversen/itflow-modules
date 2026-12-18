<?php

/*
 * Wallboard - the start page, and every setting there is: opening the board, how it looks for you,
 * the TV links and the addresses they open from. TV links and addresses are for admins only.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once __DIR__ . '/parts/access.php';

enforceUserPermission('module_support');

const WALLBOARD_VIEWS = ['all' => 'Everything', 'numbers' => 'Numbers only', 'tickets' => 'Tickets only'];
const WALLBOARD_MOTION = ['off' => 'Off', 'calm' => 'Calm', 'lively' => 'Lively'];

$wallboard_admin = !empty($session_is_admin);
$wallboard_visitor = wallboardVisitor();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();

    $what = (string) ($_POST['do'] ?? '');
    $view = isset(WALLBOARD_VIEWS[$_POST['view'] ?? '']) ? $_POST['view'] : 'all';
    $motion = isset(WALLBOARD_MOTION[$_POST['motion'] ?? '']) ? $_POST['motion'] : 'calm';
    $details = empty($_POST['details']) ? 0 : 1;
    $id = intval($_POST['id'] ?? 0);
    $name = escapeSql(mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 100));

    if ($what === 'mine') {
        $user_id = intval($session_user_id);
        mysqli_query($mysqli, "INSERT INTO mod_wallboard__users SET user_id = $user_id, user_view = '$view', user_details = $details, user_motion = '$motion'
            ON DUPLICATE KEY UPDATE user_view = '$view', user_details = $details, user_motion = '$motion'");
        flashAlert('Saved. A board you have open changes by itself.');
        redirect('/agent/custom/wallboard/');
    }

    // The rest is what others can see without signing in
    enforceAdminPermission();

    if ($what === 'tv-add' || $what === 'tv-save') {
        $fields = "tv_name = '$name', tv_view = '$view', tv_details = $details, tv_motion = '$motion'";
        if ($name === '') {
            flashAlert('Give the TV a name.', 'error');
        } elseif ($what === 'tv-add') {
            mysqli_query($mysqli, "INSERT INTO mod_wallboard__tvs SET $fields, tv_key = '" . bin2hex(random_bytes(20)) . "'");
            logAudit('Wallboard', 'Create', "$session_name made the TV link $name", 0, intval(mysqli_insert_id($mysqli)));
            flashAlert('TV link made. Open it on the TV.');
        } else {
            mysqli_query($mysqli, "UPDATE mod_wallboard__tvs SET $fields WHERE tv_id = $id");
            logAudit('Wallboard', 'Edit', "$session_name changed the TV link $name", 0, $id);
            flashAlert('Saved. The TV changes by itself within seconds.');
        }
    } elseif ($what === 'tv-remove') {
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT tv_name FROM mod_wallboard__tvs WHERE tv_id = $id"));
        mysqli_query($mysqli, "DELETE FROM mod_wallboard__tvs WHERE tv_id = $id");
        logAudit('Wallboard', 'Delete', "$session_name switched off the TV link " . escapeSql($row['tv_name'] ?? ''), 0, $id);
        flashAlert('The TV link is switched off.');
    } elseif ($what === 'address-add' || $what === 'address-tv') {
        // What was typed, or the address a TV was refused from
        $typed = $what === 'address-add' ? (string) ($_POST['address'] ?? '')
            : (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT tv_refused_address FROM mod_wallboard__tvs WHERE tv_id = $id"))[0] ?? '');
        $range = wallboardRange($typed);
        if ($wallboard_visitor === null) {
            flashAlert('First let ITFlow see visitors\' own addresses, as it says under Allowed addresses.', 'error');
        } elseif ($range === null) {
            flashAlert('That isn\'t an address or a range. It looks like 203.0.113.7 or 203.0.113.0/24.', 'error');
        } else {
            $range_sql = escapeSql($range);
            mysqli_query($mysqli, "INSERT INTO mod_wallboard__addresses SET address_range = '$range_sql', address_note = '$name' ON DUPLICATE KEY UPDATE address_note = '$name'");
            logAudit('Wallboard', 'Create', "$session_name allowed TV links from $range_sql");
            flashAlert('Allowed. A TV there opens within half a minute.');
        }
    } elseif ($what === 'address-remove') {
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT address_range FROM mod_wallboard__addresses WHERE address_id = $id"));
        mysqli_query($mysqli, "DELETE FROM mod_wallboard__addresses WHERE address_id = $id");
        logAudit('Wallboard', 'Delete', "$session_name stopped allowing TV links from " . escapeSql($row['address_range'] ?? ''));
        flashAlert('Not allowed any more. TVs there go blank within seconds.');
    }
    redirect('/agent/custom/wallboard/');
}

$mine = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT user_view, user_details, user_motion FROM mod_wallboard__users WHERE user_id = ' . intval($session_user_id)))
    ?: ['user_view' => 'all', 'user_details' => 1, 'user_motion' => 'calm'];
$tvs = $wallboard_admin ? mysqli_fetch_all(mysqli_query($mysqli, 'SELECT tv_id, tv_name, tv_key, tv_view, tv_details, tv_motion, tv_seen_at, tv_refused_address, tv_refused_at FROM mod_wallboard__tvs ORDER BY tv_name, tv_id'), MYSQLI_ASSOC) : [];
$addresses = $wallboard_admin ? mysqli_fetch_all(mysqli_query($mysqli, 'SELECT address_id, address_range, address_note FROM mod_wallboard__addresses ORDER BY address_note, address_id'), MYSQLI_ASSOC) : [];
// A connection's IPv6 addresses change, and share their first 64 bits
$suggested = $wallboard_visitor === null || wallboardAllowed($wallboard_visitor) ? '' : $wallboard_visitor . (str_contains($wallboard_visitor, ':') ? '/64' : '');

/** The choices for one screen, the same for a TV and for your own. */
function wallboardChoices(string $id, string $view, string $motion, bool $details): void
{
    ?>
    <div class="col-sm-6">
        <label class="form-label" for="view-<?= $id ?>">Shows</label>
        <select class="form-select" id="view-<?= $id ?>" name="view">
            <?php foreach (WALLBOARD_VIEWS as $value => $label) { ?><option value="<?= $value ?>" <?= $view === $value ? 'selected' : '' ?>><?= $label ?></option><?php } ?>
        </select>
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="motion-<?= $id ?>">Animations</label>
        <select class="form-select" id="motion-<?= $id ?>" name="motion">
            <?php foreach (WALLBOARD_MOTION as $value => $label) { ?><option value="<?= $value ?>" <?= $motion === $value ? 'selected' : '' ?>><?= $label ?></option><?php } ?>
        </select>
    </div>
    <div class="col-12">
        <div class="form-check">
            <input type="checkbox" class="form-check-input" id="details-<?= $id ?>" name="details" value="1" <?= $details ? 'checked' : '' ?>>
            <label class="form-check-label" for="details-<?= $id ?>">Show client names and ticket subjects</label>
        </div>
    </div>
    <?php
}

/** The start of every form here. */
function wallboardForm(int $id = 0): void
{
    ?>
    <form method="post" action="/agent/custom/wallboard/" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

// ITFlow's own pages are opened from agent/, and find their menu from there
chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <h1 class="h3 mb-0 me-auto">Wallboard</h1>
    <a class="btn btn-primary btn-lg" href="screen.php" target="_blank"><i class="fas fa-fw fa-tv me-2"></i>Open the wallboard</a>
</div>

<div class="row g-3">
    <?php if ($wallboard_admin) { ?>
    <div class="col-xl-7">
        <div class="card card-dark" id="tv-links">
            <div class="card-header py-3"><h2 class="card-title">TV links</h2></div>
            <div class="card-body">
                <p>Each TV gets its own link, which opens the wallboard without signing in. It shows every client's tickets, so it only opens from the allowed addresses.</p>
                <?php if (!$addresses) { ?>
                    <div class="alert alert-warning">No address is allowed yet, so no TV link opens. Add one under Allowed addresses.</div>
                <?php } ?>

                <?php foreach ($tvs as $tv) {
                    $tv_id = intval($tv['tv_id']);
                    $name = escapeHtml($tv['tv_name']);
                    $link = escapeHtml("https://$config_base_url/guest/custom/wallboard/?key={$tv['tv_key']}");
                    $on = $tv['tv_seen_at'] && strtotime($tv['tv_seen_at']) > time() - 120;
                    $seen = $on ? 'On now' : ($tv['tv_seen_at'] ? 'Last on ' . escapeHtml(timeAgo($tv['tv_seen_at'])) : 'Not opened yet'); ?>
                    <details class="border rounded p-3 mb-3" data-tv="<?= $tv_id ?>">
                        <summary><strong><?= $name ?></strong> <span class="badge rounded-pill <?= $on ? 'text-bg-success' : 'bg-body-secondary text-body-secondary' ?> ms-2"><?= $seen ?></span><span class="float-end text-body-secondary">Change</span></summary>
                        <?php wallboardForm($tv_id); ?>
                            <div class="row g-3 mt-1">
                                <div class="col-12">
                                    <label class="form-label" for="name-<?= $tv_id ?>">Name</label>
                                    <input type="text" class="form-control" id="name-<?= $tv_id ?>" name="name" value="<?= $name ?>" maxlength="100" required>
                                </div>
                                <?php wallboardChoices((string) $tv_id, $tv['tv_view'], $tv['tv_motion'], $tv['tv_details'] == 1); ?>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary" name="do" value="tv-save">Save</button>
                                    <button type="submit" class="btn btn-outline-danger float-end" name="do" value="tv-remove" formnovalidate>Switch off</button>
                                </div>
                            </div>
                        </form>
                    </details>
                    <div class="input-group mb-2" style="margin-top: -.5rem">
                        <input type="text" class="form-control font-monospace" value="<?= $link ?>" aria-label="Link for <?= $name ?>" readonly onfocus="this.select()">
                        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(this.previousElementSibling.value); this.textContent = 'Copied'">Copy</button>
                        <a class="btn btn-outline-secondary" href="<?= $link ?>" target="_blank" rel="noopener">Open</a>
                    </div>
                    <?php if ($tv['tv_refused_address'] && !wallboardAllowed($tv['tv_refused_address'])) { ?>
                        <?php wallboardForm($tv_id); ?>
                            <input type="hidden" name="name" value="<?= $name ?>">
                            <p class="text-danger-emphasis mb-2">Refused from <?= escapeHtml(wallboardShown($tv['tv_refused_address'])) ?>, <?= escapeHtml(timeAgo($tv['tv_refused_at'])) ?>.
                                <button type="submit" class="btn btn-sm btn-outline-primary ms-2" name="do" value="address-tv">Allow this address</button></p>
                        </form>
                    <?php } ?>
                    <hr>
                <?php } ?>

                <h3 class="h5"><?= $tvs ? 'New TV link' : 'Make the first one' ?></h3>
                <?php wallboardForm(); ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="name-new">Name</label>
                            <input type="text" class="form-control" id="name-new" name="name" maxlength="100" placeholder="Where it hangs, like Reception" required>
                        </div>
                        <?php wallboardChoices('new', 'all', 'calm', false); ?>
                        <div class="col-12 text-body-secondary">Leave names and subjects off where visitors can see the screen.</div>
                        <div class="col-12"><button type="submit" class="btn btn-primary" name="do" value="tv-add">Make the link</button></div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php } ?>

    <div class="col-xl-5">
        <?php if ($wallboard_admin) { ?>
        <div class="card card-dark mb-3" id="addresses">
            <div class="card-header py-3"><h2 class="card-title">Allowed addresses</h2></div>
            <div class="card-body">
                <p>TV links only open from these. People who sign in can open the wallboard from anywhere.</p>
                <?php if ($wallboard_visitor === null) { ?>
                    <div class="alert alert-danger">ITFlow can't tell visitors' addresses apart here, so no TV link opens. It is behind a proxy: let the proxy set <code>X-Forwarded-For</code> to the visitor's address alone,
                        and add <code>CONST_GET_IP_METHOD</code> to config.php. <a href="https://docs.itflow.org/install/config-php#proxy" target="_blank" rel="noopener">How to</a></div>
                <?php } ?>
                <?php foreach ($addresses as $row) {
                    $range = escapeHtml(wallboardShown($row['address_range']));
                    $note = escapeHtml($row['address_note']); ?>
                    <?php wallboardForm(intval($row['address_id'])); ?>
                        <div class="d-flex align-items-center gap-2 py-2 border-bottom">
                            <span class="font-monospace"><?= $range ?></span>
                            <span class="text-body-secondary me-auto"><?= $note ?></span>
                            <?php if (str_ends_with($row['address_range'], '/0')) { ?><span class="badge text-bg-danger">Everyone</span><?php } ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger" name="do" value="address-remove" aria-label="Stop allowing <?= $range ?>">Remove</button>
                        </div>
                    </form>
                <?php } ?>
                <?php wallboardForm(); ?>
                    <div class="row g-2 mt-2">
                        <div class="col-sm-6">
                            <label class="form-label" for="address">Address or range</label>
                            <input type="text" class="form-control font-monospace" id="address" name="address" value="<?= escapeHtml($suggested) ?>" maxlength="50" placeholder="203.0.113.0/24" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="address-name">Where</label>
                            <input type="text" class="form-control" id="address-name" name="name" maxlength="100" placeholder="Main office">
                        </div>
                        <?php if ($suggested !== '') { ?><div class="col-12 text-body-secondary">You are on <?= escapeHtml($suggested) ?> now. A TV on the same network usually has the same address.</div><?php } ?>
                        <div class="col-12"><button type="submit" class="btn btn-primary" name="do" value="address-add">Allow</button></div>
                    </div>
                </form>
            </div>
        </div>
        <?php } ?>

        <div class="card card-dark" id="mine">
            <div class="card-header py-3"><h2 class="card-title">Your own view</h2></div>
            <?php wallboardForm(); ?>
                <div class="card-body">
                    <p>How the wallboard looks when you open it yourself.</p>
                    <div class="row g-3"><?php wallboardChoices('mine', $mine['user_view'], $mine['user_motion'], $mine['user_details'] == 1); ?></div>
                </div>
                <div class="card-footer"><button type="submit" class="btn btn-primary" name="do" value="mine">Save</button></div>
            </form>
        </div>
    </div>
</div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
