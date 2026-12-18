<?php

/*
 * Wallboard - the counters, the urgent tickets and who has how many.
 * Inside index.php on the first load, on its own for each refresh. The counters use the
 * same conditions as ITFlow's ticket list (agent/tickets.php), so the numbers match it.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_support');
header('Cache-Control: no-store');

// Only the clients this user may see
$wallboard_scope = clientScopeSql('ticket_client_id');
$wallboard_from = 'FROM tickets
    LEFT JOIN clients ON ticket_client_id = client_id
    LEFT JOIN users ON ticket_assigned_to = user_id
    LEFT JOIN ticket_statuses ON ticket_status = ticket_status_id';

$wallboard_counters = projectTicketsShows([
    'open' => ['label' => 'Open', 'where' => TICKET_OPEN_SQL],
    'unassigned' => ['label' => 'Unassigned', 'where' => TICKET_OPEN_SQL . ' AND ticket_assigned_to = 0', 'alarm' => 'warn'],
    'reply' => ['label' => 'Needs reply', 'where' => ticketNeedsReplySql(), 'alarm' => 'warn'],
    'waiting' => ['label' => 'Waiting', 'where' => ticketWaitingSql()],
    'overdue' => ['label' => 'Overdue', 'where' => ticketOverdueSql(), 'alarm' => 'late'],
    'today' => ['label' => 'Booked today', 'where' => TICKET_OPEN_SQL . ' AND DATE(ticket_schedule) = CURDATE()'],
], TICKET_OPEN_SQL, 0);
unset($wallboard_counters['projects']);

$wallboard_sums = [];
foreach ($wallboard_counters as $key => $counter) {
    $wallboard_sums[] = "SUM({$counter['where']}) AS `$key`";
}
$wallboard_counts = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT ' . implode(', ', $wallboard_sums) . " $wallboard_from WHERE " . TICKET_OPEN_SQL . " $wallboard_scope"));

// Open tickets by the deadline running now: the first response's until it is answered, then the resolution's, or its own due date if that is sooner
$wallboard_sla_due = 'IF(ticket_sla_id > 0 AND COALESCE(ticket_status_pauses_sla, 0) = 0, IF(ticket_first_response_at IS NULL, ticket_response_due_at, ticket_resolution_due_at), NULL)';
$wallboard_due = "LEAST(COALESCE($wallboard_sla_due, ticket_due_at), COALESCE(ticket_due_at, $wallboard_sla_due))";
$wallboard_sql = mysqli_query($mysqli, "SELECT ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_priority, ticket_client_id, " . ticketInternalColumnSql() . ",
        ticket_resolved_at, ticket_closed_at, ticket_due_at, ticket_sla_id, ticket_first_response_at, ticket_response_due_at, ticket_resolution_due_at,
        ticket_response_sla_met, ticket_resolution_sla_met, ticket_response_sla_alert_stage, ticket_resolution_sla_alert_stage, ticket_status_pauses_sla,
        client_name, user_name, $wallboard_due AS wallboard_due
    $wallboard_from
    WHERE {$wallboard_counters['open']['where']} $wallboard_scope AND $wallboard_due IS NOT NULL
    ORDER BY wallboard_due ASC, tickets.ticket_id ASC
    LIMIT 12");

$wallboard_agents = mysqli_query($mysqli, "SELECT user_name, COUNT(*) AS open_tickets, SUM(" . ticketOverdueSql() . ") AS overdue_tickets
    $wallboard_from
    WHERE {$wallboard_counters['open']['where']} $wallboard_scope AND ticket_assigned_to > 0
    GROUP BY user_id, user_name
    ORDER BY open_tickets DESC, user_name ASC
    LIMIT 10");
$wallboard_agents = mysqli_fetch_all($wallboard_agents, MYSQLI_ASSOC);
$wallboard_most = max([1, ...array_map('intval', array_column($wallboard_agents, 'open_tickets'))]);

?>
<ul class="counters">
    <?php foreach ($wallboard_counters as $key => $counter) {
        $count = intval($wallboard_counts[$key] ?? 0); ?>
        <li class="<?= $count > 0 ? ($counter['alarm'] ?? '') : '' ?>"><strong><?= $count ?></strong> <?= $counter['label'] ?></li>
    <?php } ?>
</ul>
<section class="urgent">
    <h2>Next due</h2>
    <?php if (!mysqli_num_rows($wallboard_sql)) { ?>
        <p class="none">No open ticket has a deadline.</p>
    <?php } else { ?>
    <table>
        <thead><tr><th>Due</th><th>Ticket</th><th>Client</th><th>Priority</th><th>Assigned</th></tr></thead>
        <tbody>
        <?php while ($row = mysqli_fetch_assoc($wallboard_sql)) {
            $attention = ticketAttention(ticketSlaState($row), ticketDueState($row));
            $subject = escapeHtml($row['ticket_subject']);
            $number = escapeHtml($row['ticket_prefix'] . $row['ticket_number']);
            $client = escapeHtml(ticketClientLabel($row));
            $priority = escapeHtml($row['ticket_priority']);
            $agent = escapeHtml($row['user_name']);
            ?>
            <tr class="<?= $attention === 'danger' ? 'late' : ($attention === 'warning' ? 'warn' : '') ?>">
                <td class="due"><?= escapeHtml(timeAgo($row['wallboard_due'])) ?></td>
                <td class="subject"><span class="number"><?= $number ?></span> <?= $subject ?></td>
                <td><?= $client ?></td>
                <td><?= $priority ?></td>
                <td><?= $agent !== '' ? $agent : '<em>Nobody</em>' ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    <?php } ?>
</section>
<section class="agents">
    <h2>Open per technician</h2>
    <?php if (!$wallboard_agents) { ?>
        <p class="none">No open ticket is assigned.</p>
    <?php } ?>
    <ul>
        <?php foreach ($wallboard_agents as $row) {
            $name = escapeHtml($row['user_name']);
            $open = intval($row['open_tickets']);
            $overdue = intval($row['overdue_tickets']); ?>
            <li>
                <span class="name"><?= $name ?></span>
                <span class="number"><?= $open ?><?= $overdue ? " <em>$overdue overdue</em>" : '' ?></span>
                <span class="bar"><span style="width: <?= round($open / $wallboard_most * 100) ?>%"></span></span>
            </li>
        <?php } ?>
    </ul>
</section>
