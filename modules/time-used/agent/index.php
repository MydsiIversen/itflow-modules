<?php

/*
 * Time used - how many hours went to each client, and which clients see theirs in the portal. Nobody does
 * until an admin ticks them. The menu item in the portal is there as long as one client is ticked.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');

const TIME_USED_PAGE = '/agent/custom/time-used/';
const TIME_USED_PORTAL = '/client/custom/time-used/hours.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();
    enforceAdminPermission();
    $chosen = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['clients'] ?? [])))));
    $fields = 'settings_names = ' . (empty($_POST['names']) ? 0 : 1) . ', settings_billable = ' . (empty($_POST['billable']) ? 0 : 1);
    mysqli_query($mysqli, "INSERT INTO mod_time_used__settings SET settings_id = 1, $fields ON DUPLICATE KEY UPDATE $fields");
    // Archived clients aren't on the list, so what they had is left alone
    mysqli_query($mysqli, 'DELETE FROM mod_time_used__clients WHERE client_id IN (SELECT client_id FROM clients WHERE client_archived_at IS NULL)');
    if ($chosen) {
        mysqli_query($mysqli, 'INSERT IGNORE INTO mod_time_used__clients (client_id) SELECT client_id FROM clients WHERE client_id IN (' . implode(',', $chosen) . ')');
    }
    // The portal's menu shows the same links to every client, so the link is only there when somebody can use it
    mysqli_query($mysqli, "DELETE FROM custom_links WHERE custom_link_uri = '" . TIME_USED_PORTAL . "'");
    if ($chosen) {
        mysqli_query($mysqli, "INSERT INTO custom_links SET custom_link_name = 'Time used', custom_link_description = 'Hours spent on your tickets', custom_link_uri = '" . TIME_USED_PORTAL . "', custom_link_icon = 'clock', custom_link_location = 3, custom_link_new_tab = 0");
    }
    logAudit('Time used', 'Edit', "$session_name chose " . count($chosen) . ' clients who see their hours in the portal');
    flashAlert($chosen ? 'Saved. ' . count($chosen) . (count($chosen) === 1 ? ' client sees' : ' clients see') . ' their hours in the portal.' : 'Saved. No client sees their hours');
    redirect(TIME_USED_PAGE);
}

$settings = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT settings_names, settings_billable FROM mod_time_used__settings WHERE settings_id = 1')) ?: ['settings_names' => 0, 'settings_billable' => 0];
$billable = $settings['settings_billable'] ? ' AND ticket_billable = 1' : '';
$hours = [];
$sql = mysqli_query($mysqli, "SELECT ticket_client_id, DATE_FORMAT(ticket_reply_created_at, '%Y-%m') AS month, SUM(TIME_TO_SEC(ticket_reply_time_worked)) AS seconds FROM ticket_replies JOIN tickets ON ticket_id = ticket_reply_ticket_id
    WHERE ticket_reply_archived_at IS NULL AND ticket_archived_at IS NULL AND ticket_reply_time_worked IS NOT NULL AND ticket_reply_created_at >= DATE_FORMAT(NOW() - INTERVAL 1 MONTH, '%Y-%m-01') $billable" . clientScopeSql('ticket_client_id') . ' GROUP BY ticket_client_id, month');
while ($row = mysqli_fetch_assoc($sql)) {
    $hours[intval($row['ticket_client_id'])][$row['month']] = intval($row['seconds']);
}
$months = [date('Y-m'), date('Y-m', strtotime('first day of last month'))];
$clients = mysqli_fetch_all(mysqli_query($mysqli, 'SELECT clients.client_id, client_name, shown.client_id IS NOT NULL AS shown FROM clients LEFT JOIN mod_time_used__clients AS shown ON shown.client_id = clients.client_id
    WHERE client_archived_at IS NULL' . clientScopeSql('clients.client_id') . ' ORDER BY client_name'), MYSQLI_ASSOC);
$text = fn(int $seconds) => $seconds ? intdiv($seconds, 3600) . ':' . sprintf('%02d', intdiv($seconds % 3600, 60)) : '-';

chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<form method="post" action="<?= TIME_USED_PAGE ?>">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0 me-auto">Time used</h1>
        <?php if ($session_is_admin) { ?><button type="submit" class="btn btn-primary">Save</button><?php } ?>
    </div>
    <?php if ($session_is_admin) { ?>
        <?php if (!moduleOn('portal')) { ?><div class="alert alert-warning">The client portal is switched off, so clients can't see anything yet.</div><?php } ?>
        <p class="text-body-secondary">Tick the clients who may see their hours in the client portal. They get a page called Time used, with the hours on each ticket. A contact who only sees their own tickets only sees the hours on those.</p>
        <div class="d-flex flex-wrap gap-4 mb-3">
            <div class="form-check"><input type="checkbox" class="form-check-input" id="names" name="names" value="1" <?= $settings['settings_names'] ? 'checked' : '' ?>><label class="form-check-label" for="names">Also show who did the work</label></div>
            <div class="form-check"><input type="checkbox" class="form-check-input" id="billable" name="billable" value="1" <?= $settings['settings_billable'] ? 'checked' : '' ?>><label class="form-check-label" for="billable">Only count billable tickets</label></div>
        </div>
    <?php } ?>
    <div class="card card-dark">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr>
                    <?php if ($session_is_admin) { ?><th><div class="form-check mb-0"><input type="checkbox" class="form-check-input" id="everyone" onclick="document.querySelectorAll('[name=\'clients[]\']').forEach(box => { box.checked = this.checked; })"><label class="form-check-label" for="everyone">In the portal</label></div></th><?php } ?>
                    <th>Client</th><th class="text-end"><?= date('F') ?></th><th class="text-end"><?= date('F', strtotime('first day of last month')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($clients as $client) { $id = intval($client['client_id']); ?>
                    <tr>
                        <?php if ($session_is_admin) { ?><td><input type="checkbox" class="form-check-input" name="clients[]" value="<?= $id ?>" aria-label="<?= escapeHtml($client['client_name']) ?> sees their hours" <?= $client['shown'] ? 'checked' : '' ?>></td><?php } ?>
                        <td><?= escapeHtml($client['client_name']) ?></td>
                        <?php foreach ($months as $month) { ?><td class="text-end"><?= $text($hours[$id][$month] ?? 0) ?></td><?php } ?>
                    </tr>
                <?php } ?>
                <?php if (!$clients) { ?><tr><td colspan="4" class="text-center text-body-secondary py-4">No clients yet.</td></tr><?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</form>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
