<?php

/*
 * Wallboard - the counters, the urgent tickets, who has how many and what just happened.
 * The counters use the same conditions as ITFlow's ticket list (agent/tickets.php), so the numbers match it.
 *
 * $wallboard: view (all, numbers or tickets), details (client names and subjects), motion (off, calm or lively),
 * scope (SQL for the clients that may be seen)
 */

isset($wallboard) || exit;

/** Time left in its largest whole unit, like 18 minutes or 3 days - with "late" once it has passed. */
function wallboardTimeLeft(int $seconds): string
{
    $units = ['year' => 365 * 86400, 'month' => 30 * 86400, 'day' => 86400, 'hour' => 3600, 'minute' => 60];
    foreach ($units as $unit => $length) {
        $count = max(intdiv(abs($seconds), $length), $unit === 'minute' ? 1 : 0);
        if ($count) {
            break;
        }
    }
    return "$count $unit" . ($count === 1 ? '' : 's') . ($seconds < 0 ? ' late' : '');
}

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
$wallboard_open = "{$wallboard_counters['open']['where']} {$wallboard['scope']}";

$wallboard_sums = [];
foreach ($wallboard_counters as $key => $counter) {
    $wallboard_sums[] = "SUM({$counter['where']}) AS `$key`";
}
$wallboard_counts = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT ' . implode(', ', $wallboard_sums) . " $wallboard_from WHERE " . TICKET_OPEN_SQL . " {$wallboard['scope']}"));

// The new files of an update reach a screen that is never reloaded by hand: it reloads itself when this changes
$wallboard_build = max(array_map('filemtime', [...glob(dirname(__DIR__) . '/*'), ...glob(__DIR__ . '/*')]));

?>
<div id="meta" data-now="<?= time() ?>" data-build="<?= $wallboard_build ?>" data-view="<?= escapeHtml($wallboard['view']) ?>" data-motion="<?= escapeHtml($wallboard['motion']) ?>"></div>
<ul class="counters">
    <?php foreach ($wallboard_counters as $key => $counter) {
        $count = intval($wallboard_counts[$key] ?? 0); ?>
        <li data-counter="<?= $key ?>" class="<?= $count > 0 ? ($counter['alarm'] ?? '') : '' ?>"><strong><?= $count ?></strong> <?= $counter['label'] ?></li>
    <?php } ?>
</ul>
<?php

if ($wallboard['view'] !== 'numbers') {
    // By the deadline running now: the first response's until it is answered, then the resolution's, or its own due date if that is sooner
    $wallboard_sla_due = 'IF(ticket_sla_id > 0 AND COALESCE(ticket_status_pauses_sla, 0) = 0, IF(ticket_first_response_at IS NULL, ticket_response_due_at, ticket_resolution_due_at), NULL)';
    $wallboard_due = "LEAST(COALESCE($wallboard_sla_due, ticket_due_at), COALESCE(ticket_due_at, $wallboard_sla_due))";
    $wallboard_sql = mysqli_query($mysqli, "SELECT ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_priority, ticket_client_id, " . ticketInternalColumnSql() . ",
            client_name, user_name, $wallboard_due AS wallboard_due
        $wallboard_from
        WHERE $wallboard_open AND $wallboard_due IS NOT NULL
        ORDER BY wallboard_due ASC, tickets.ticket_id ASC
        LIMIT 12");
    ?>
<section class="urgent">
    <h2>Next due</h2>
    <?php if (!mysqli_num_rows($wallboard_sql)) { ?>
        <p class="none">No open ticket has a deadline.</p>
    <?php } else { ?>
    <table>
        <thead><tr><th>Due</th><th>Ticket</th><?php if ($wallboard['details']) { ?><th>Client</th><?php } ?><th>Priority</th><th>Assigned</th></tr></thead>
        <tbody>
        <?php while ($row = mysqli_fetch_assoc($wallboard_sql)) {
            $ticket_id = intval($row['ticket_id']);
            $due = intval(strtotime($row['wallboard_due']));
            $due_text = wallboardTimeLeft($due - time());
            $number = escapeHtml($row['ticket_prefix'] . $row['ticket_number']);
            $subject = $wallboard['details'] ? escapeHtml($row['ticket_subject']) : '';
            $client = escapeHtml(ticketClientLabel($row));
            $priority = escapeHtml($row['ticket_priority']);
            $agent = escapeHtml($row['user_name']);
            ?>
            <tr data-key="ticket-<?= $ticket_id ?>" data-due="<?= $due ?>">
                <td class="due"><?= $due_text ?></td>
                <td class="subject"><span class="number"><?= $number ?></span> <?= $subject ?></td>
                <?php if ($wallboard['details']) { ?><td><?= $client ?></td><?php } ?>
                <td><?= $priority ?></td>
                <td><?= $agent !== '' ? $agent : '<em>Nobody</em>' ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    <?php } ?>
</section>
    <?php
}

?>
<div class="side">
<?php

if ($wallboard['view'] !== 'tickets') {
    $wallboard_agents = mysqli_fetch_all(mysqli_query($mysqli, "SELECT user_id, user_name, COUNT(*) AS open_tickets, SUM(" . ticketOverdueSql() . ") AS overdue_tickets
        $wallboard_from
        WHERE $wallboard_open AND ticket_assigned_to > 0
        GROUP BY user_id, user_name
        ORDER BY open_tickets DESC, user_name ASC
        LIMIT 8"), MYSQLI_ASSOC);
    $wallboard_most = max([1, ...array_map('intval', array_column($wallboard_agents, 'open_tickets'))]);
    ?>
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
            <li data-key="agent-<?= intval($row['user_id']) ?>">
                <span class="name"><?= $name ?></span>
                <span class="number"><?= $open ?><?= $overdue ? " <em>$overdue overdue</em>" : '' ?></span>
                <span class="bar"><span style="width: <?= round($open / $wallboard_most * 100) ?>%"></span></span>
            </li>
        <?php } ?>
    </ul>
</section>
    <?php
}

// New and done in the last day, newest first
$wallboard_events = mysqli_query($mysqli, "SELECT ticket_id, ticket_prefix, ticket_number, ticket_subject, user_name, what, happened_at FROM (
        (SELECT ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_assigned_to, 'new' AS what, ticket_created_at AS happened_at FROM tickets
            WHERE ticket_created_at BETWEEN NOW() - INTERVAL 1 DAY AND NOW() {$wallboard['scope']} ORDER BY ticket_created_at DESC LIMIT 6)
        UNION ALL
        (SELECT ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_assigned_to, 'done' AS what, ticket_resolved_at AS happened_at FROM tickets
            WHERE ticket_resolved_at BETWEEN NOW() - INTERVAL 1 DAY AND NOW() {$wallboard['scope']} ORDER BY ticket_resolved_at DESC LIMIT 6)
    ) AS happened LEFT JOIN users ON ticket_assigned_to = user_id ORDER BY happened_at DESC, ticket_id DESC LIMIT 6");

?>
<section class="latest">
    <h2>Latest</h2>
    <?php if (!mysqli_num_rows($wallboard_events)) { ?>
        <p class="none">Nothing new in the last day.</p>
    <?php } ?>
    <ul>
        <?php while ($row = mysqli_fetch_assoc($wallboard_events)) {
            $what = $row['what'] === 'done' ? 'done' : 'new';
            $number = escapeHtml($row['ticket_prefix'] . $row['ticket_number']);
            $subject = $wallboard['details'] ? escapeHtml($row['ticket_subject']) : '';
            $by = $what === 'done' && $row['user_name'] ? ' by ' . escapeHtml($row['user_name']) : ''; ?>
            <li data-key="<?= $what ?>-<?= intval($row['ticket_id']) ?>" class="<?= $what ?>">
                <span class="what"><?= $what === 'done' ? "Resolved$by" : 'New ticket' ?></span>
                <span class="when" data-at="<?= intval(strtotime($row['happened_at'])) ?>"></span>
                <span class="which"><?= $number ?> <?= $subject ?></span>
            </li>
        <?php } ?>
    </ul>
</section>
</div>
