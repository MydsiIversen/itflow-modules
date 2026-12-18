<?php

/*
 * Status page - what works, what doesn't, and how the last 90 days went. An event is a problem (levels 1
 * to 3) or planned work (0), with a start and, once it is over, an end.
 */

const STATUS_LEVELS = [0 => 'Planned work', 1 => 'Slow or unstable', 2 => 'Partly down', 3 => 'Down'];
const STATUS_DAYS = 90;

/** Everything the page shows. Events are those going on, coming up, or of the last 90 days, newest first. */
function statusAll(): array
{
    global $mysqli;
    $rows = fn(string $sql) => mysqli_fetch_all(mysqli_query($mysqli, $sql), MYSQLI_ASSOC);
    $services = [];
    foreach ($rows('SELECT service_id, service_name, service_note, service_created_at FROM mod_status_page__services ORDER BY service_order, service_id') as $row) {
        $services[intval($row['service_id'])] = $row;
    }
    $events = [];
    foreach ($rows('SELECT event_id, event_level, event_title, event_from, event_until FROM mod_status_page__events
        WHERE event_until IS NULL OR event_until > NOW() - INTERVAL ' . STATUS_DAYS . ' DAY ORDER BY event_from DESC, event_id DESC') as $row) {
        $from = strtotime($row['event_from']);
        $until = $row['event_until'] === null ? null : strtotime($row['event_until']);
        $state = $from > time() ? 'planned' : ($until === null || $until > time() ? 'now' : 'over');
        $events[intval($row['event_id'])] = ['id' => intval($row['event_id']), 'level' => intval($row['event_level']), 'title' => $row['event_title'], 'from' => $from, 'until' => $until, 'state' => $state, 'services' => [], 'updates' => []];
    }
    foreach ($rows('SELECT event_id, service_id FROM mod_status_page__event_services') as $row) {
        if (isset($events[intval($row['event_id'])], $services[intval($row['service_id'])])) {
            $events[intval($row['event_id'])]['services'][] = intval($row['service_id']);
        }
    }
    foreach ($rows('SELECT event_id, update_text, update_created_at FROM mod_status_page__updates ORDER BY update_created_at DESC, update_id DESC') as $row) {
        if (isset($events[intval($row['event_id'])])) {
            $events[intval($row['event_id'])]['updates'][] = ['text' => $row['update_text'], 'at' => strtotime($row['update_created_at'])];
        }
    }
    return ['services' => $services, 'events' => $events];
}

/** How a service is doing: null when all is well, or the worst that is going on (planned work counts least). */
function statusNow(array $events, int $service_id = 0): ?int
{
    $levels = [];
    foreach ($events as $event) {
        if ($event['state'] === 'now' && (!$service_id || in_array($service_id, $event['services'], true))) {
            $levels[] = $event['level'];
        }
    }
    return $levels ? max($levels) : null;
}

/** The worst of each of the last 90 days for a service, oldest first: [date => level or null]. Planned work doesn't count against a day. */
function statusHistory(array $events, int $service_id): array
{
    $days = [];
    for ($i = STATUS_DAYS - 1; $i >= 0; $i--) {
        $days[date('Y-m-d', strtotime("today -$i days"))] = null;
    }
    foreach ($events as $event) {
        if ($event['level'] === 0 || $event['from'] > time() || !in_array($service_id, $event['services'], true)) {
            continue;
        }
        $last = date('Y-m-d', min($event['until'] ?? time(), time()));
        foreach ($days as $day => $level) {
            if ($day >= date('Y-m-d', $event['from']) && $day <= $last) {
                $days[$day] = max($level ?? 0, $event['level']);
            }
        }
    }
    return $days;
}
