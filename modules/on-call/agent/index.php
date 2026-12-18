<?php

/*
 * On call - who is on now, who is next, taking over somebody's hours, and the list everyone takes turns by.
 * Everybody on support sees it, whoever may work on tickets can take a shift, and admins set up the turns.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once __DIR__ . '/parts/rota.php';

enforceUserPermission('module_support');

const ON_CALL_PAGE = '/agent/custom/on-call/';
const ON_CALL_LENGTHS = [1 => 'A day', 7 => 'A week', 14 => 'Two weeks', 28 => 'Four weeks'];

$can_swap = lookupUserPermission('module_support') >= 2;
$settings = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT settings_start, settings_days, settings_handover FROM mod_on_call__settings WHERE settings_id = 1'));
$agents = [];
$sql = mysqli_query($mysqli, 'SELECT user_id, user_name, user_avatar FROM users WHERE user_type = 1 AND user_status = 1 AND user_service_account = 0 AND user_archived_at IS NULL ORDER BY user_name');
while ($row = mysqli_fetch_assoc($sql)) {
    $agents[intval($row['user_id'])] = $row;
}
// Somebody who left doesn't get a turn
$people = [];
$sql = mysqli_query($mysqli, 'SELECT user_id, person_phone FROM mod_on_call__people ORDER BY person_order, user_id');
while ($row = mysqli_fetch_assoc($sql)) {
    if (isset($agents[intval($row['user_id'])])) {
        $people[intval($row['user_id'])] = $row['person_phone'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();
    $what = (string) ($_POST['do'] ?? '');
    $user_id = intval($_POST['user_id'] ?? 0);
    $name = escapeSql($agents[$user_id]['user_name'] ?? '');

    if ($what === 'swap-add') {
        enforceUserPermission('module_support', 2);
        $from = strtotime((string) ($_POST['from'] ?? ''));
        $until = strtotime((string) ($_POST['until'] ?? ''));
        if (!isset($agents[$user_id])) {
            flashAlert('Choose who takes it.', 'error');
        } elseif (!$from || !$until || $until <= $from) {
            flashAlert('The end has to be after the start.', 'error');
        } elseif ($until <= time()) {
            flashAlert('That is over already.', 'error');
        } else {
            [$from_sql, $until_sql] = [date('Y-m-d H:i:00', $from), date('Y-m-d H:i:00', $until)];
            $note = escapeSql(mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 200));
            mysqli_query($mysqli, "INSERT INTO mod_on_call__swaps SET swap_from = '$from_sql', swap_until = '$until_sql', user_id = $user_id, swap_note = '$note', swap_created_by = " . intval($session_user_id));
            logAudit('On call', 'Create', "$session_name put $name on call from $from_sql to $until_sql", 0, intval(mysqli_insert_id($mysqli)));
            flashAlert(escapeHtml($agents[$user_id]['user_name']) . ' is on call then');
        }
        redirect(ON_CALL_PAGE);
    }
    if ($what === 'swap-remove') {
        enforceUserPermission('module_support', 2);
        $id = intval($_POST['id'] ?? 0);
        mysqli_query($mysqli, "DELETE FROM mod_on_call__swaps WHERE swap_id = $id");
        logAudit('On call', 'Delete', "$session_name took back an on-call change", 0, $id);
        flashAlert('Taken back. The usual turn counts again.');
        redirect(ON_CALL_PAGE);
    }

    // The rest is how the turns go
    enforceAdminPermission();
    if ($what === 'add' && isset($agents[$user_id])) {
        $phone = escapeSql(mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 50));
        mysqli_query($mysqli, "INSERT INTO mod_on_call__people SET user_id = $user_id, person_phone = '$phone', person_order = (SELECT n FROM (SELECT COALESCE(MAX(person_order), 0) + 1 AS n FROM mod_on_call__people) AS last)
            ON DUPLICATE KEY UPDATE person_phone = '$phone'");
        if (!$settings) {
            // Weeks start on the Monday that was, so somebody is on call right away
            mysqli_query($mysqli, "INSERT IGNORE INTO mod_on_call__settings SET settings_id = 1, settings_start = '" . date('Y-m-d', strtotime('monday this week')) . "'");
        }
        logAudit('On call', 'Edit', "$session_name added $name to the on-call turns");
        flashAlert(escapeHtml($agents[$user_id]['user_name']) . ' takes turns now');
    } elseif ($what === 'remove') {
        mysqli_query($mysqli, "DELETE FROM mod_on_call__people WHERE user_id = $user_id");
        logAudit('On call', 'Edit', "$session_name took $name off the on-call turns");
        flashAlert('Off the list');
    } elseif ($what === 'up' && isset($people[$user_id])) {
        $order = array_keys($people);
        $place = array_search($user_id, $order, true);
        if ($place > 0) {
            [$order[$place - 1], $order[$place]] = [$order[$place], $order[$place - 1]];
        }
        foreach ($order as $n => $id) {
            mysqli_query($mysqli, 'UPDATE mod_on_call__people SET person_order = ' . ($n + 1) . " WHERE user_id = $id");
        }
    } elseif ($what === 'turns') {
        $start = strtotime((string) ($_POST['start'] ?? ''));
        $handover = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($_POST['handover'] ?? '')) ? $_POST['handover'] : '';
        $days = isset(ON_CALL_LENGTHS[intval($_POST['days'] ?? 0)]) ? intval($_POST['days']) : 7;
        if (!$start || $handover === '') {
            flashAlert('Fill in the first day and the time of handover.', 'error');
        } else {
            $fields = "settings_start = '" . date('Y-m-d', $start) . "', settings_days = $days, settings_handover = '$handover:00'";
            mysqli_query($mysqli, "INSERT INTO mod_on_call__settings SET settings_id = 1, $fields ON DUPLICATE KEY UPDATE $fields");
            logAudit('On call', 'Edit', "$session_name changed how on-call turns go");
            flashAlert('Saved');
        }
    }
    redirect(ON_CALL_PAGE);
}

// From now until everybody has had a turn, and at least a month
$settings = $settings ?: ['settings_start' => date('Y-m-d', strtotime('monday this week')), 'settings_days' => 7, 'settings_handover' => '09:00:00'];
$now = new DateTimeImmutable();
$until = $now->modify('+' . min(180, max(28, intval($settings['settings_days']) * (count($people) + 1))) . ' days');
$swaps = mysqli_fetch_all(mysqli_query($mysqli, "SELECT swap_id, swap_from, swap_until, user_id, swap_note FROM mod_on_call__swaps WHERE swap_until > NOW() AND user_id IN (" . implode(',', array_keys($agents) ?: [0]) . ') ORDER BY swap_id'), MYSQLI_ASSOC);
$plan = onCallPlan($settings, array_keys($people), $swaps, $now, $until);
$current = $plan && $plan[0]['user_id'] ? $plan[0] : null;

$when = fn(DateTimeImmutable $at) => $at->format('D, M j') . ' at ' . $at->format('g:i A');
$face = fn(int $id, string $size = '') => userAvatar($id, $agents[$id]['user_name'], $agents[$id]['user_avatar'], $size);
$form = function (array $hidden = []): void {
    echo '<form method="post" action="' . ON_CALL_PAGE . '" autocomplete="off"><input type="hidden" name="csrf_token" value="' . $_SESSION['csrf_token'] . '">';
    foreach ($hidden as $key => $value) {
        echo '<input type="hidden" name="' . $key . '" value="' . intval($value) . '">';
    }
};

chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<h1 class="h3 mb-3">On call</h1>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card card-dark mb-3" id="now">
            <div class="card-body d-flex align-items-center gap-3">
                <?php if ($current) { $phone = $people[$current['user_id']] ?? ''; ?>
                    <?= $face($current['user_id'], 'lg') ?>
                    <div class="flex-grow-1">
                        <div class="text-body-secondary">On call now</div>
                        <div class="h4 mb-0"><?= escapeHtml($agents[$current['user_id']]['user_name']) ?></div>
                        <div>Until <?= escapeHtml($when($current['until'])) ?><?= $current['swap'] && $current['swap']['swap_note'] !== '' ? ' · ' . escapeHtml($current['swap']['swap_note']) : '' ?></div>
                    </div>
                    <?php if ($phone !== '') { ?><a class="btn btn-primary" href="tel:<?= escapeHtml(preg_replace('/[^\d+]/', '', $phone)) ?>"><i class="fas fa-fw fa-phone me-1"></i><?= escapeHtml($phone) ?></a><?php } ?>
                <?php } else { ?>
                    <div><div class="h5 mb-1">Nobody is on call</div><div class="text-body-secondary"><?= $session_is_admin ? 'Add the people who take turns, and the first is on call right away.' : 'An admin can add the people who take turns.' ?></div></div>
                <?php } ?>
            </div>
        </div>

        <?php if ($plan) { ?>
        <div class="card card-dark" id="plan">
            <div class="card-header py-3"><h2 class="card-title">Coming up</h2></div>
            <ul class="list-group list-group-flush">
                <?php foreach (array_slice($plan, 1) as $shift) { if (!$shift['user_id']) { continue; } ?>
                <li class="list-group-item d-flex align-items-center gap-3">
                    <?= $face($shift['user_id'], 'sm') ?>
                    <div class="flex-grow-1"><strong><?= escapeHtml($agents[$shift['user_id']]['user_name']) ?></strong>
                        <?php if ($shift['swap']) { ?><span class="badge rounded-pill text-bg-warning ms-1">Change</span> <span class="text-body-secondary"><?= escapeHtml($shift['swap']['swap_note']) ?></span><?php } ?></div>
                    <div class="text-end small"><?= escapeHtml($when($shift['from'])) ?><br><span class="text-body-secondary">until <?= escapeHtml($when($shift['until'])) ?></span></div>
                </li>
                <?php } ?>
            </ul>
        </div>
        <?php } ?>
    </div>

    <div class="col-lg-5">
        <?php if ($can_swap) { ?>
        <div class="card card-dark mb-3" id="swap">
            <div class="card-header py-3"><h2 class="card-title">Take over some hours</h2></div>
            <div class="card-body">
                <?php $form(); ?>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label" for="swap-user">Who</label>
                            <select class="form-select" id="swap-user" name="user_id">
                                <?php foreach ($agents as $id => $agent) { ?><option value="<?= $id ?>" <?= $id === intval($session_user_id) ? 'selected' : '' ?>><?= escapeHtml($agent['user_name']) ?></option><?php } ?>
                            </select>
                        </div>
                        <div class="col-sm-6"><label class="form-label" for="swap-from">From</label><input type="datetime-local" class="form-control" id="swap-from" name="from" value="<?= $now->modify('+1 hour')->format('Y-m-d\TH:00') ?>" required></div>
                        <div class="col-sm-6"><label class="form-label" for="swap-until">Until</label><input type="datetime-local" class="form-control" id="swap-until" name="until" value="<?= $now->modify('+25 hours')->format('Y-m-d\TH:00') ?>" required></div>
                        <div class="col-12"><label class="form-label" for="swap-note">Why</label><input type="text" class="form-control" id="swap-note" name="note" maxlength="200" placeholder="Optional"></div>
                        <div class="col-12"><button type="submit" class="btn btn-primary" name="do" value="swap-add">Save</button></div>
                    </div>
                </form>
                <?php foreach ($swaps as $swap) { ?>
                    <?php $form(['id' => $swap['swap_id']]); ?>
                        <div class="d-flex align-items-center gap-2 border-top pt-2 mt-2 small">
                            <span class="flex-grow-1"><strong><?= escapeHtml($agents[intval($swap['user_id'])]['user_name']) ?></strong>, <?= escapeHtml($when(new DateTimeImmutable($swap['swap_from']))) ?> until <?= escapeHtml($when(new DateTimeImmutable($swap['swap_until']))) ?></span>
                            <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap" name="do" value="swap-remove">Take back</button>
                        </div>
                    </form>
                <?php } ?>
            </div>
        </div>
        <?php } ?>

        <?php if ($session_is_admin) { ?>
        <div class="card card-dark" id="turns">
            <div class="card-header py-3"><h2 class="card-title">Taking turns</h2></div>
            <div class="card-body">
                <?php $n = 0; foreach ($people as $id => $phone) { $n++; ?>
                    <?php $form(['user_id' => $id]); ?>
                        <div class="d-flex align-items-center gap-2 pb-2 mb-2 border-bottom">
                            <span class="text-body-secondary"><?= $n ?></span><?= $face($id, 'sm') ?>
                            <span class="flex-grow-1"><?= escapeHtml($agents[$id]['user_name']) ?><?php if ($phone !== '') { ?> <span class="small text-body-secondary"><?= escapeHtml($phone) ?></span><?php } ?></span>
                            <?php if ($n > 1) { ?><button type="submit" class="btn btn-sm btn-outline-secondary" name="do" value="up" aria-label="Move <?= escapeHtml($agents[$id]['user_name']) ?> up"><i class="fas fa-arrow-up"></i></button><?php } ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger" name="do" value="remove">Remove</button>
                        </div>
                    </form>
                <?php } ?>
                <?php if ($left = array_diff_key($agents, $people)) { $form(); ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-5"><label class="form-label" for="add-user">Add</label><select class="form-select" id="add-user" name="user_id"><?php foreach ($left as $id => $agent) { ?><option value="<?= $id ?>"><?= escapeHtml($agent['user_name']) ?></option><?php } ?></select></div>
                        <div class="col-sm-4"><label class="form-label" for="add-phone">Phone</label><input type="tel" class="form-control" id="add-phone" name="phone" maxlength="50" placeholder="Optional"></div>
                        <div class="col-sm-3"><button type="submit" class="btn btn-primary w-100" name="do" value="add">Add</button></div>
                    </div>
                </form>
                <?php } ?>
                <?php if ($people) { $form(); ?>
                    <div class="row g-2 align-items-end mt-2 pt-2 border-top">
                        <div class="col-sm-6"><label class="form-label" for="turn-days">Each turn lasts</label><select class="form-select" id="turn-days" name="days"><?php foreach (ON_CALL_LENGTHS as $days => $label) { ?><option value="<?= $days ?>" <?= intval($settings['settings_days']) === $days ? 'selected' : '' ?>><?= $label ?></option><?php } ?></select></div>
                        <div class="col-sm-6"><label class="form-label" for="turn-time">Handed over at</label><input type="time" class="form-control" id="turn-time" name="handover" value="<?= escapeHtml(substr($settings['settings_handover'], 0, 5)) ?>" required></div>
                        <div class="col-sm-6"><label class="form-label" for="turn-start">The first person started</label><input type="date" class="form-control" id="turn-start" name="start" value="<?= escapeHtml($settings['settings_start']) ?>" required></div>
                        <div class="col-sm-6"><button type="submit" class="btn btn-primary" name="do" value="turns">Save</button></div>
                    </div>
                </form>
                <?php } ?>
            </div>
        </div>
        <?php } ?>
    </div>
</div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
