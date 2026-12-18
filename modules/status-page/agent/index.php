<?php

/*
 * Status page - saying that something is down, adding news, planning work, and the services it is about.
 * Whoever may work on tickets keeps it up to date; admins choose the services and switch the page on.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once __DIR__ . '/parts/status.php';

enforceUserPermission('module_support');

const STATUS_PAGE = '/agent/custom/status-page/';

$can_edit = lookupUserPermission('module_support') >= 2;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();
    $what = (string) ($_POST['do'] ?? '');
    $id = intval($_POST['id'] ?? 0);
    $typed = fn(string $name, int $length) => escapeSql(mb_substr(trim((string) ($_POST[$name] ?? '')), 0, $length));

    if (in_array($what, ['problem', 'plan', 'news', 'over', 'delete'], true)) {
        enforceUserPermission('module_support', 2);
        $text = $typed('text', 2000);
        if ($what === 'problem' || $what === 'plan') {
            $title = $typed('title', 150);
            $level = $what === 'plan' ? 0 : min(3, max(1, intval($_POST['level'] ?? 1)));
            $from = $what === 'plan' ? strtotime((string) ($_POST['from'] ?? '')) : time();
            $until = $what === 'plan' ? strtotime((string) ($_POST['until'] ?? '')) : null;
            $services = array_filter(array_map('intval', (array) ($_POST['services'] ?? [])));
            if ($title === '') {
                flashAlert('Say in a few words what it is.', 'error');
            } elseif (!$services) {
                flashAlert('Tick what it is about.', 'error');
            } elseif ($what === 'plan' && (!$from || !$until || $until <= $from)) {
                flashAlert('The end has to be after the start.', 'error');
            } else {
                mysqli_query($mysqli, "INSERT INTO mod_status_page__events SET event_level = $level, event_title = '$title', event_from = '" . date('Y-m-d H:i:s', $from) . "', event_until = " . ($until ? "'" . date('Y-m-d H:i:s', $until) . "'" : 'NULL'));
                $id = intval(mysqli_insert_id($mysqli));
                mysqli_query($mysqli, "INSERT INTO mod_status_page__event_services (event_id, service_id) SELECT $id, service_id FROM mod_status_page__services WHERE service_id IN (" . implode(',', $services) . ')');
                if ($text !== '') {
                    mysqli_query($mysqli, "INSERT INTO mod_status_page__updates SET event_id = $id, update_text = '$text'");
                }
                logAudit('Status page', 'Create', "$session_name put on the status page: $title", 0, $id);
                flashAlert('It is on the status page');
            }
        } elseif ($what === 'news' && $text !== '') {
            mysqli_query($mysqli, "INSERT INTO mod_status_page__updates (event_id, update_text) SELECT event_id, '$text' FROM mod_status_page__events WHERE event_id = $id");
            logAudit('Status page', 'Edit', "$session_name added news on the status page", 0, $id);
            flashAlert('Added');
        } elseif ($what === 'over') {
            if ($text !== '') {
                mysqli_query($mysqli, "INSERT INTO mod_status_page__updates (event_id, update_text) SELECT event_id, '$text' FROM mod_status_page__events WHERE event_id = $id");
            }
            mysqli_query($mysqli, "UPDATE mod_status_page__events SET event_until = NOW() WHERE event_id = $id AND event_from <= NOW()");
            logAudit('Status page', 'Edit', "$session_name marked something as solved on the status page", 0, $id);
            flashAlert('Solved. It stays under The last two weeks');
        } elseif ($what === 'delete') {
            foreach (['updates', 'event_services', 'events'] as $table) {
                mysqli_query($mysqli, "DELETE FROM mod_status_page__$table WHERE event_id = $id");
            }
            logAudit('Status page', 'Delete', "$session_name took something off the status page", 0, $id);
            flashAlert('Taken off the page');
        }
        redirect(STATUS_PAGE);
    }

    // What is on the page, and whether anybody can open it
    enforceAdminPermission();
    if ($what === 'service-add' && $typed('name', 100) !== '') {
        mysqli_query($mysqli, "INSERT INTO mod_status_page__services SET service_name = '" . $typed('name', 100) . "', service_note = '" . $typed('note', 200) . "', service_order = (SELECT n FROM (SELECT COALESCE(MAX(service_order), 0) + 1 AS n FROM mod_status_page__services) AS last)");
        logAudit('Status page', 'Edit', "$session_name added " . $typed('name', 100) . ' to the status page');
        flashAlert('Added');
    } elseif ($what === 'service-remove') {
        mysqli_query($mysqli, "DELETE FROM mod_status_page__event_services WHERE service_id = $id");
        mysqli_query($mysqli, "DELETE FROM mod_status_page__services WHERE service_id = $id");
        logAudit('Status page', 'Edit', "$session_name took a service off the status page", 0, $id);
        flashAlert('Taken off the page');
    } elseif ($what === 'service-up') {
        $order = array_keys(statusAll()['services']);
        $place = array_search($id, $order, true);
        if ($place) {
            [$order[$place - 1], $order[$place]] = [$order[$place], $order[$place - 1]];
            foreach ($order as $n => $service_id) {
                mysqli_query($mysqli, 'UPDATE mod_status_page__services SET service_order = ' . ($n + 1) . " WHERE service_id = $service_id");
            }
        }
    } elseif ($what === 'settings') {
        $public = empty($_POST['public']) ? 0 : 1;
        $fields = "settings_public = $public, settings_intro = '" . $typed('intro', 300) . "'";
        mysqli_query($mysqli, "INSERT INTO mod_status_page__settings SET settings_id = 1, $fields ON DUPLICATE KEY UPDATE $fields");
        logAudit('Status page', 'Edit', "$session_name " . ($public ? 'opened the status page to everyone' : 'closed the status page'));
        flashAlert($public ? 'Saved. Anyone with the link can open the page' : 'Saved. Nobody outside can open the page');
    }
    redirect(STATUS_PAGE);
}

$all = statusAll();
$settings = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT settings_public, settings_intro FROM mod_status_page__settings WHERE settings_id = 1')) ?: ['settings_public' => 0, 'settings_intro' => ''];
$worst = statusNow($all['events']);
$link = "https://$config_base_url/guest/custom/status-page/";
$tone = [0 => 'primary', 1 => 'warning', 2 => 'warning', 3 => 'danger'];
$open = array_filter($all['events'], fn($event) => $event['state'] !== 'over');
$form = function (int $id = 0): void {
    echo '<form method="post" action="' . STATUS_PAGE . '" autocomplete="off"><input type="hidden" name="csrf_token" value="' . $_SESSION['csrf_token'] . '"><input type="hidden" name="id" value="' . $id . '">';
};
$about = function (string $id) use ($all): void { ?>
    <div class="col-12">
        <div class="form-label">What it is about</div>
        <?php foreach ($all['services'] as $service_id => $service) { ?>
            <div class="form-check form-check-inline">
                <input type="checkbox" class="form-check-input" id="<?= $id ?>-<?= $service_id ?>" name="services[]" value="<?= $service_id ?>" <?= count($all['services']) === 1 ? 'checked' : '' ?>>
                <label class="form-check-label" for="<?= $id ?>-<?= $service_id ?>"><?= escapeHtml($service['service_name']) ?></label>
            </div>
        <?php } ?>
    </div>
<?php };

chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Status page</h1>
    <span class="badge rounded-pill me-auto text-bg-<?= $worst === null ? 'success' : $tone[$worst] ?>"><?= $worst === null ? 'Everything is working' : STATUS_LEVELS[$worst] ?></span>
    <?php if ($settings['settings_public']) { ?><a class="btn btn-primary" href="<?= escapeHtml($link) ?>" target="_blank" rel="noopener">Open the page</a><?php } else { ?><a class="btn btn-outline-secondary" href="preview.php" target="_blank">Preview</a><?php } ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <?php foreach ($open as $event) { ?>
        <div class="card card-dark mb-3">
            <div class="card-body">
                <div class="d-flex align-items-start gap-2"><h2 class="h5 mb-1 flex-grow-1"><?= escapeHtml($event['title']) ?></h2><span class="badge rounded-pill text-bg-<?= $tone[$event['level']] ?>"><?= STATUS_LEVELS[$event['level']] ?></span></div>
                <p class="text-body-secondary small mb-2"><?= escapeHtml(implode(', ', array_map(fn($id) => $all['services'][$id]['service_name'], $event['services']))) ?> · <?= $event['state'] === 'planned' ? 'starts' : 'since' ?> <?= formatDateTime(date('Y-m-d H:i:s', $event['from'])) ?><?= $event['until'] ? ' until ' . formatDateTime(date('Y-m-d H:i:s', $event['until'])) : '' ?></p>
                <?php foreach ($event['updates'] as $update) { ?><p class="mb-1"><span class="text-body-secondary small"><?= date('H:i', $update['at']) ?></span> <?= nl2br(escapeHtml($update['text'])) ?></p><?php } ?>
                <?php if ($can_edit) { $form($event['id']); ?>
                    <label class="visually-hidden" for="text-<?= $event['id'] ?>">News</label>
                    <textarea class="form-control my-2" id="text-<?= $event['id'] ?>" name="text" rows="2" maxlength="2000" placeholder="What's new? Clients read this."></textarea>
                    <button type="submit" class="btn btn-primary btn-sm" name="do" value="news">Add news</button>
                    <?php if ($event['state'] === 'now') { ?><button type="submit" class="btn btn-success btn-sm" name="do" value="over"><?= $event['level'] ? 'Solved' : 'Done' ?></button><?php } ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm float-end" name="do" value="delete">Take off the page</button>
                </form><?php } ?>
            </div>
        </div>
        <?php } ?>

        <?php if (!$all['services']) { ?>
            <div class="alert alert-info"><?= $session_is_admin ? 'Start by adding what clients use, under Services: email, backup, the phones.' : 'An admin has to add the services first.' ?></div>
        <?php } elseif ($can_edit) { ?>
        <div class="card card-dark mb-3" id="problem">
            <div class="card-header py-3"><h2 class="card-title">Something is wrong</h2></div>
            <div class="card-body"><?php $form(); ?>
                <div class="row g-2">
                    <div class="col-sm-8"><label class="form-label" for="problem-title">In a few words</label><input type="text" class="form-control" id="problem-title" name="title" maxlength="150" placeholder="Email arrives late" required></div>
                    <div class="col-sm-4"><label class="form-label" for="problem-level">How bad</label><select class="form-select" id="problem-level" name="level"><?php foreach ([1, 2, 3] as $level) { ?><option value="<?= $level ?>"><?= STATUS_LEVELS[$level] ?></option><?php } ?></select></div>
                    <?php $about('problem'); ?>
                    <div class="col-12"><label class="form-label" for="problem-text">What clients should know</label><textarea class="form-control" id="problem-text" name="text" rows="2" maxlength="2000" placeholder="We are looking into it. Nothing gets lost."></textarea></div>
                    <div class="col-12"><button type="submit" class="btn btn-primary" name="do" value="problem">Put it on the page</button></div>
                </div>
            </form></div>
        </div>
        <details class="card card-dark" id="plan">
            <summary class="card-header py-3"><span class="card-title">Plan some work</span></summary>
            <div class="card-body"><?php $form(); ?>
                <div class="row g-2">
                    <div class="col-12"><label class="form-label" for="plan-title">In a few words</label><input type="text" class="form-control" id="plan-title" name="title" maxlength="150" placeholder="New mail server" required></div>
                    <div class="col-sm-6"><label class="form-label" for="plan-from">From</label><input type="datetime-local" class="form-control" id="plan-from" name="from" value="<?= date('Y-m-d', strtotime('tomorrow')) ?>T20:00" required></div>
                    <div class="col-sm-6"><label class="form-label" for="plan-until">Until</label><input type="datetime-local" class="form-control" id="plan-until" name="until" value="<?= date('Y-m-d', strtotime('tomorrow')) ?>T22:00" required></div>
                    <?php $about('plan'); ?>
                    <div class="col-12"><label class="form-label" for="plan-text">What clients should know</label><textarea class="form-control" id="plan-text" name="text" rows="2" maxlength="2000"></textarea></div>
                    <div class="col-12"><button type="submit" class="btn btn-primary" name="do" value="plan">Put it on the page</button></div>
                </div>
            </form></div>
        </details>
        <?php } ?>
    </div>

    <?php if ($session_is_admin) { ?>
    <div class="col-lg-5">
        <div class="card card-dark mb-3" id="public">
            <div class="card-header py-3"><h2 class="card-title">The page</h2></div>
            <div class="card-body"><?php $form(); ?>
                <div class="form-check form-switch mb-2">
                    <input type="checkbox" class="form-check-input" role="switch" id="public-on" name="public" value="1" <?= $settings['settings_public'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="public-on">Anyone with the link can open it</label>
                </div>
                <div class="input-group mb-2">
                    <input type="text" class="form-control font-monospace" value="<?= escapeHtml($link) ?>" aria-label="Link to the status page" readonly onfocus="this.select()">
                    <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(this.previousElementSibling.value); this.textContent = 'Copied'">Copy</button>
                </div>
                <label class="form-label" for="intro">A line for when all is well</label>
                <input type="text" class="form-control mb-2" id="intro" name="intro" value="<?= escapeHtml($settings['settings_intro']) ?>" maxlength="300" placeholder="Trouble anyway? Call us on 555 0100.">
                <button type="submit" class="btn btn-primary" name="do" value="settings">Save</button>
            </form></div>
        </div>
        <div class="card card-dark" id="services">
            <div class="card-header py-3"><h2 class="card-title">Services</h2></div>
            <div class="card-body">
                <?php $first = true; foreach ($all['services'] as $id => $service) { $form($id); ?>
                    <div class="d-flex align-items-center gap-2 pb-2 mb-2 border-bottom">
                        <span class="flex-grow-1"><?= escapeHtml($service['service_name']) ?> <span class="small text-body-secondary"><?= escapeHtml($service['service_note']) ?></span></span>
                        <?php if (!$first) { ?><button type="submit" class="btn btn-sm btn-outline-secondary" name="do" value="service-up" aria-label="Move <?= escapeHtml($service['service_name']) ?> up"><i class="fas fa-arrow-up"></i></button><?php } ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger" name="do" value="service-remove">Remove</button>
                    </div>
                </form><?php $first = false; } ?>
                <?php $form(); ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-5"><label class="form-label" for="service-name">Name</label><input type="text" class="form-control" id="service-name" name="name" maxlength="100" placeholder="Email" required></div>
                        <div class="col-sm-4"><label class="form-label" for="service-note">What it is</label><input type="text" class="form-control" id="service-note" name="note" maxlength="200" placeholder="Optional"></div>
                        <div class="col-sm-3"><button type="submit" class="btn btn-primary w-100" name="do" value="service-add">Add</button></div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php } ?>
</div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
