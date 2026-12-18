<?php

/*
 * Time used - a client's hours in their portal: each of the last twelve months, and the tickets of the one
 * they pick. Only for clients an admin ticked, and only the tickets this contact may see.
 */

header("Content-Security-Policy: default-src 'self'");

require_once $_SERVER['DOCUMENT_ROOT'] . '/client/includes/inc_all.php';

$shown = mysqli_fetch_row(mysqli_query($mysqli, 'SELECT 1 FROM mod_time_used__clients WHERE client_id = ' . intval($session_client_id)));
$settings = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT settings_names, settings_billable FROM mod_time_used__settings WHERE settings_id = 1')) ?: ['settings_names' => 0, 'settings_billable' => 0];
$months = [];
for ($i = 0; $i < 12; $i++) {
    $months[date('Y-m', strtotime("first day of -$i month"))] = 0;
}
$month = isset($months[$_GET['month'] ?? '']) ? $_GET['month'] : date('Y-m');
$tickets = [];
if ($shown) {
    $from = 'FROM ticket_replies JOIN tickets ON tickets.ticket_id = ticket_reply_ticket_id LEFT JOIN users ON user_id = ticket_reply_by
        WHERE ' . portalTicketScopeSql() . ' AND tickets.ticket_archived_at IS NULL AND ticket_reply_archived_at IS NULL AND TIME_TO_SEC(ticket_reply_time_worked) > 0' . ($settings['settings_billable'] ? ' AND tickets.ticket_billable = 1' : '');
    $sql = mysqli_query($mysqli, "SELECT DATE_FORMAT(ticket_reply_created_at, '%Y-%m') AS month, SUM(TIME_TO_SEC(ticket_reply_time_worked)) AS seconds $from AND ticket_reply_created_at >= '" . array_key_last($months) . "-01' GROUP BY month");
    while ($row = mysqli_fetch_assoc($sql)) {
        $months[$row['month']] = intval($row['seconds']);
    }
    $sql = mysqli_query($mysqli, "SELECT tickets.ticket_id, tickets.ticket_prefix, tickets.ticket_number, tickets.ticket_subject, SUM(TIME_TO_SEC(ticket_reply_time_worked)) AS seconds, GROUP_CONCAT(DISTINCT user_name ORDER BY user_name SEPARATOR ', ') AS people
        $from AND ticket_reply_created_at >= '$month-01' AND ticket_reply_created_at < '$month-01' + INTERVAL 1 MONTH GROUP BY tickets.ticket_id, tickets.ticket_prefix, tickets.ticket_number, tickets.ticket_subject ORDER BY seconds DESC, tickets.ticket_id DESC");
    $tickets = mysqli_fetch_all($sql, MYSQLI_ASSOC);
}
$text = fn(int $seconds) => intdiv($seconds, 3600) . ':' . sprintf('%02d', intdiv($seconds % 3600, 60));
$named = fn(string $month) => date('F Y', strtotime("$month-01"));
?>

<div class="itflow-portal-page-head">
    <div>
        <h1>Time used</h1>
        <p><?= portalSeesAllTickets() ? 'Hours we spent on tickets for ' . escapeHtml($session_client_name) : 'Hours we spent on your tickets' ?></p>
    </div>
</div>

<?php if (!$shown) { ?>
    <div class="card"><div class="card-body"><p class="mb-0">Your hours aren't shown here. Ask us if you'd like to see them.</p></div></div>
<?php } else { ?>
<div class="row g-3">
    <div class="col-lg-4 order-2 order-lg-1">
        <div class="card">
            <div class="list-group list-group-flush">
                <?php $most = max($months) ?: 1; foreach ($months as $key => $seconds) { ?>
                    <a class="list-group-item list-group-item-action<?= $key === $month ? ' active' : '' ?>" href="hours.php?month=<?= $key ?>" <?= $key === $month ? 'aria-current="true"' : '' ?>>
                        <span class="d-flex justify-content-between"><span><?= $named($key) ?></span><strong><?= $text($seconds) ?></strong></span>
                        <progress class="w-100 d-block" max="<?= $most ?>" value="<?= $seconds ?>" aria-hidden="true"></progress>
                    </a>
                <?php } ?>
            </div>
        </div>
    </div>
    <div class="col-lg-8 order-1 order-lg-2">
        <div class="card">
            <div class="card-header d-flex justify-content-between"><h2 class="h5 mb-0"><?= $named($month) ?></h2><strong><?= $text($months[$month]) ?> hours</strong></div>
            <?php if ($tickets) { ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Ticket</th><?php if ($settings['settings_names']) { ?><th>Who</th><?php } ?><th class="text-end">Hours</th></tr></thead>
                    <tbody>
                    <?php foreach ($tickets as $ticket) { ?>
                        <tr>
                            <td><a href="/client/ticket.php?id=<?= intval($ticket['ticket_id']) ?>"><?= escapeHtml($ticket['ticket_subject']) ?></a><div class="small text-body-secondary"><?= escapeHtml($ticket['ticket_prefix'] . $ticket['ticket_number']) ?></div></td>
                            <?php if ($settings['settings_names']) { ?><td><?= escapeHtml($ticket['people'] ?? '') ?></td><?php } ?>
                            <td class="text-end"><?= $text(intval($ticket['seconds'])) ?></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php } else { ?><div class="card-body text-body-secondary">No time was spent in <?= $named($month) ?>.</div><?php } ?>
        </div>
    </div>
</div>
<?php } ?>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/client/includes/footer.php';
