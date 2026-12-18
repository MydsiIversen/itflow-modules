<?php

/*
 * On call - whose turn it is. Turns follow the list of people from the first day, each as many days long
 * and handed over at the same time of day, also when the clocks change. A swap wins over the turn it is in,
 * and the newest swap over an older one.
 */

/** The turn a moment is in: [the person's place in the list, from, until]. */
function onCallTurn(string $start, int $days, string $handover, int $people, DateTimeImmutable $at): array
{
    $first = new DateTimeImmutable("$start $handover");
    // Before today's handover it is still yesterday's turn
    $day = $at->format('H:i:s') < $first->format('H:i:s') ? $at->modify('-1 day') : $at;
    $since = intval((new DateTimeImmutable($start, new DateTimeZone('UTC')))->diff(new DateTimeImmutable($day->format('Y-m-d'), new DateTimeZone('UTC')))->format('%r%a'));
    $turn = intval(floor($since / $days));
    $from = new DateTimeImmutable($first->modify(sprintf('%+d days', $turn * $days))->format('Y-m-d') . " $handover");
    return [(($turn % $people) + $people) % $people, $from, new DateTimeImmutable($from->modify("+$days days")->format('Y-m-d') . " $handover")];
}

/**
 * Who is on call from $from until $until, one after another: ['user_id', 'from', 'until', 'swap' => its row or null].
 * $people is a list of user ids in order, $swaps rows of the swaps table, oldest first.
 */
function onCallPlan(array $settings, array $people, array $swaps, DateTimeImmutable $from, DateTimeImmutable $until): array
{
    if (!$people && !$swaps) {
        return [];
    }
    $turn = fn(DateTimeImmutable $at) => $people ? onCallTurn($settings['settings_start'], max(1, intval($settings['settings_days'])), $settings['settings_handover'], count($people), $at) : null;
    $plan = [];
    for ($at = $from; $at < $until && count($plan) < 500;) {
        $own = $turn($at);
        $who = $own ? $people[$own[0]] : 0;
        $ends = $own ? $own[2] : $until;
        $starts = $own ? $own[1] : $at;
        $on = null;
        foreach ($swaps as $swap) {
            $swap_from = new DateTimeImmutable($swap['swap_from']);
            $swap_until = new DateTimeImmutable($swap['swap_until']);
            if ($swap_from <= $at && $swap_until > $at) {
                $on = $swap;
            } elseif ($swap_from > $at && $swap_from < $ends) {
                $ends = $swap_from;
            }
        }
        if ($on) {
            $who = intval($on['user_id']);
            $starts = new DateTimeImmutable($on['swap_from']);
            $ends = min(new DateTimeImmutable($on['swap_until']), ...array_map(fn($swap) => new DateTimeImmutable($swap['swap_from']),
                array_filter($swaps, fn($swap) => $swap['swap_id'] > $on['swap_id'] && new DateTimeImmutable($swap['swap_from']) > $at)) ?: [new DateTimeImmutable($on['swap_until'])]);
        }
        $last = count($plan) - 1;
        if ($last >= 0 && $plan[$last]['user_id'] === $who && ($plan[$last]['swap']['swap_id'] ?? 0) === ($on['swap_id'] ?? 0)) {
            $plan[$last]['until'] = $ends;
        } else {
            $plan[] = ['user_id' => $who, 'from' => $last < 0 ? $starts : $at, 'until' => $ends, 'swap' => $on];
        }
        $at = $ends;
    }
    return $plan;
}
