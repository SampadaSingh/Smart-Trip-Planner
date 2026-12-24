<?php

declare(strict_types=1);

namespace App\Algorithms;

use App\Data\DirectedTravelMatrix;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use InvalidArgumentException;

final class ScheduleOptimizer
{
    public function __construct(
        private readonly int $maxDays = 14,
        private readonly int $maxVisits = 60,
        private readonly int $maxVisitsPerDay = 12,
        private readonly int $maxBreaksPerDay = 4,
        private readonly int $maxDayStates = 256,
        private readonly int $maxRepairs = 20,
    ) {
        if (min($maxDays, $maxVisits, $maxVisitsPerDay, $maxBreaksPerDay, $maxDayStates) < 1 || $maxRepairs < 0) {
            throw new InvalidArgumentException('Invalid scheduling resource limits.');
        }
    }

    /** The same limits, checking an order exactly as given. */
    public function withoutRepairs(): self
    {
        return new self($this->maxDays, $this->maxVisits, $this->maxVisitsPerDay, $this->maxBreaksPerDay, $this->maxDayStates, 0);
    }

    /**
     * @param  array<string, list<string>>  $orders  Date => initial visit IDs, including mandatory visits.
     * @param  array  $constraints  The dated planning snapshot documented in docs/ALGORITHMS.md.
     */
    public function optimize(array $constraints, array $orders, DirectedTravelMatrix $matrix): array
    {
        if ($this->exceedsLimits($constraints)) {
            return $this->assessment([$this->issue('input_limit', true)], null)
                + ['timeline' => [], 'orders' => [], 'removed' => [], 'repairs_attempted' => 0, 'day_states' => 0, 'termination' => 'input_limit'];
        }
        $snapshot = $this->prepare($constraints);
        if (array_diff_key($orders, $snapshot['days'])) {
            throw new InvalidArgumentException('Orders must refer to dates in the planning snapshot.');
        }
        $orders = array_replace(array_fill_keys(array_keys($snapshot['days']), []), $orders);
        $seenVisits = [];
        foreach ($orders as $order) {
            if (! array_is_list($order)) {
                throw new InvalidArgumentException('Each day order must be a list of visits.');
            }
            foreach ($order as $id) {
                if (! is_string($id) || ! isset($snapshot['visits'][$id]) || isset($seenVisits[$id])) {
                    throw new InvalidArgumentException('Orders must contain distinct visit IDs from the snapshot.');
                }
                $seenVisits[$id] = true;
            }
        }

        $states = $repairs = 0;
        $current = $this->evaluate($snapshot, $orders, $matrix, $states);
        $best = $current;
        $visited = [serialize($orders) => true];
        while ($current['status'] !== 'feasible' && $repairs < $this->maxRepairs) {
            $next = null;
            foreach ($this->repairs($snapshot, $current) as $proposal) {
                $key = serialize($proposal);
                if (isset($visited[$key])) {
                    continue;
                }
                $visited[$key] = true;
                $repairs++;
                $candidate = $this->evaluate($snapshot, $proposal, $matrix, $states);
                if ($this->rank($candidate) < $this->rank($best)) {
                    $best = $candidate;
                }
                if ($next === null || $this->rank($candidate) < $this->rank($next)) {
                    $next = $candidate;
                }
                if ($candidate['status'] === 'feasible' || $repairs >= $this->maxRepairs) {
                    break;
                }
                // Advance after a useful change so multiple independent failures can be repaired.
                if ($this->rank($candidate) < $this->rank($current)) {
                    break;
                }
            }
            if ($next === null || ($this->rank($next) >= $this->rank($current) && $repairs >= $this->maxRepairs)) {
                break;
            }
            $current = $next;
        }
        $current = $best;
        $removed = [];
        foreach (array_diff(array_keys($seenVisits), array_merge(...array_values($current['orders']))) as $id) {
            $removed[] = ['visit' => (string) $id, 'code' => 'optional_visit_removed_during_repair'];
        }

        return $current + [
            'removed' => $removed, 'repairs_attempted' => $repairs, 'day_states' => $states,
            'termination' => $current['status'] === 'feasible' ? 'feasible' : ($repairs >= $this->maxRepairs ? 'repair_limit' : 'no_untried_repair'),
        ];
    }

    /**
     * @param  array<string, list<array>>  $timeline  Date => events using Unix-second instants.
     */
    public function validate(array $constraints, array $timeline, DirectedTravelMatrix $matrix): array
    {
        if ($this->exceedsLimits($constraints)) {
            return $this->assessment([$this->issue('input_limit', true)], null);
        }

        return $this->validatePlan($this->prepare($constraints), $timeline, $matrix);
    }

    /**
     * Keep every requested visit and shorten the travel time of one day: neighbour swaps, which can also repair an order
     * that does not fit, then 2-opt. Every accepted order passed the complete schedule check.
     *
     * @param  array<int, string>  $anchors  Zero-based visit index => visit that must stay there.
     * @return array The schedule, with "optimization": the figures before and after, the accepted moves and the reason to stop.
     */
    public function optimizeDay(array $constraints, array $orders, string $date, DirectedTravelMatrix $matrix, array $anchors = []): array
    {
        if (! isset($orders[$date])) {
            throw new InvalidArgumentException('The selected day is outside the itinerary.');
        }
        $exact = $this->withoutRepairs();
        $best = $exact->optimize($constraints, $orders, $matrix);
        $bestOrders = $orders;
        $before = $this->dayFigures($best, $date, $matrix);
        $swaps = [];
        $travel = fn (array $result) => $result['status'] === 'feasible' ? $result['days'][$date]['travel_seconds'] : null;
        $tried = [serialize($orders[$date]) => true];
        for ($pass = 0; $pass < min(24, count($orders[$date]) ** 2); $pass++) {
            $improved = false;
            foreach ($bestOrders[$date] as $index => $_) {
                if ($index + 1 >= count($bestOrders[$date])) {
                    break;
                }
                if (isset($anchors[$index]) || isset($anchors[$index + 1])) {
                    continue;
                }
                $candidateOrders = $bestOrders;
                [$candidateOrders[$date][$index], $candidateOrders[$date][$index + 1]] =
                    [$candidateOrders[$date][$index + 1], $candidateOrders[$date][$index]];
                $key = serialize($candidateOrders[$date]);
                if (isset($tried[$key])) {
                    continue;
                }
                $tried[$key] = true;
                $candidate = $exact->optimize($constraints, $candidateOrders, $matrix);
                $candidateTravel = $candidate['days'][$date]['travel_seconds'] ?? PHP_INT_MAX;
                $bestTravel = $best['days'][$date]['travel_seconds'] ?? PHP_INT_MAX;
                if ($candidate['status'] === 'feasible' && ($best['status'] !== 'feasible' || $candidateTravel < $bestTravel)) {
                    $swaps[] = ['first' => $index, 'last' => $index + 1, 'before' => $travel($best), 'after' => $candidateTravel];
                    $best = $candidate;
                    $bestOrders = $candidateOrders;
                    $improved = true;
                    break;
                }
            }
            if (! $improved) {
                break;
            }
        }
        $reason = 'no_feasible_order';
        if ($best['status'] === 'feasible') {
            $order = $bestOrders[$date];
            $locations = array_map(fn ($id) => $constraints['visits'][$id]['location'], array_combine($order, $order));
            $day = $constraints['days'][$date];
            $route = (new TwoOpt(maxStops: $this->maxVisitsPerDay))->improve($order, $locations, $matrix, $day['origin'], $day['endpoint'] ?? null,
                function (array $proposal) use (&$best, $exact, $constraints, $orders, $date, $matrix, $travel): bool {
                    $candidate = $exact->optimize($constraints, array_replace($orders, [$date => $proposal]), $matrix);
                    // Breaks at a place of their own add legs that the bare visit route does not see.
                    if ($candidate['status'] !== 'feasible' || $travel($candidate) >= $travel($best)) {
                        return false;
                    }
                    $best = $candidate;

                    return true;
                }, $anchors);
            $reason = $route['reason'];
            foreach ($route['swaps'] as $swap) {
                $swaps[] = ['before' => (int) ceil($swap['before']), 'after' => (int) ceil($swap['after'])] + $swap;
            }
        }
        $after = $this->dayFigures($best, $date, $matrix);

        return $best + ['optimization' => ['objective' => 'seconds', 'improved' => $after !== null && ($before === null || $after['travel_seconds'] < $before['travel_seconds']),
            'before' => $before, 'after' => $after, 'swaps' => $swaps, 'reason' => $reason]];
    }

    /** Order, travel time, distance and transport cost of a feasible day, read from its timeline. Null when it is not feasible. */
    private function dayFigures(array $result, string $date, DirectedTravelMatrix $matrix): ?array
    {
        if ($result['status'] !== 'feasible') {
            return null;
        }
        $meters = $cost = $unpriced = $estimated = 0;
        foreach ($result['timeline'][$date] as $event) {
            if ($event['type'] === 'travel') {
                $leg = $matrix->leg($event['from'], $event['to'], $date);
                $meters += $leg['meters'];
                $cost += $leg['cost_minor'];
                $unpriced += (int) ! empty($leg['unpriced']);
                $estimated += (int) (! empty($leg['estimated']) || ($matrix->source['distance_type'] ?? null) === 'estimated');
            }
        }

        return ['order' => $result['orders'][$date], 'travel_seconds' => $result['days'][$date]['travel_seconds'], 'meters' => (int) round($meters),
            'cost_minor' => $cost, 'unpriced_legs' => $unpriced, 'estimated_legs' => $estimated];
    }

    private function evaluate(array $snapshot, array $orders, DirectedTravelMatrix $matrix, int &$states): array
    {
        $timeline = $blocked = $issues = [];
        foreach ($snapshot['days'] as $date => $day) {
            [$events, $failure] = $this->scheduleDay($snapshot, $date, $day, $orders[$date], $matrix, $states);
            $timeline[$date] = $events;
            if ($failure !== null) {
                $issues[] = $failure;
                $blocked[$date] = true;
            }
        }
        $validated = $this->validatePlan($snapshot, $timeline, $matrix);
        foreach ($validated['reasons'] as $reason) {
            // A truncated day already reports the insertion that blocked it. Missing downstream events
            // are consequences of that interruption and should not turn unknown evidence into a hard failure.
            $code = $reason['code'];
            $interruptedVisit = $code === 'required_visit_missing'
                && array_filter(array_intersect_key($orders, $blocked), fn ($order) => in_array($reason['visit'], $order, true));
            if ($blocked && ($interruptedVisit || in_array($code, ['required_destination', 'origin_discontinuity'], true)
                || (isset($blocked[$reason['day'] ?? '']) && in_array($code, ['endpoint_missing', 'break_missing'], true)))) {
                continue;
            }
            if (! in_array($reason, $issues, true)) {
                $issues[] = $reason;
            }
        }

        return $this->assessment($issues, $validated['known_cost_minor'], $blocked !== [] || $validated['total_cost_minor'] === null)
            + ['timeline' => $timeline, 'orders' => $orders, 'days' => $validated['days']];
    }

    private function scheduleDay(array $snapshot, string $date, array $day, array $order, DirectedTravelMatrix $matrix, int &$states): array
    {
        if ($day['origin'] === null || ($day['requires_endpoint'] && $day['endpoint'] === null)) {
            return [[], $this->issue('unknown_endpoint', true, ['day' => $date])];
        }
        if (count($order) > $day['max_visits']) {
            return [[], $this->issue('daily_visit_limit', false, ['day' => $date, 'required' => count($order), 'available' => $day['max_visits']])];
        }
        $pending = [['visits' => 0, 'breaks' => 0, 'at' => $day['from'], 'location' => $day['origin'], 'events' => []]];
        $breakIds = array_keys($day['breaks']);
        $best = [];
        $bestComplete = null;
        $failure = null;
        $expanded = 0;
        $available = $snapshot['budget_minor'];
        foreach ($snapshot['fixed_costs_minor'] as $amount) {
            if ($available !== null && $amount !== null) {
                $available = max(0, $available - $amount);
            }
        }
        while ($pending && $expanded < $this->maxDayStates) {
            $expanded++;
            $states++;
            $state = array_pop($pending);
            $visitId = $order[$state['visits']] ?? null;
            $breakId = $breakIds[$state['breaks']] ?? null;
            if ($visitId === null && $breakId === null) {
                [$events, , $issue] = $day['endpoint'] === null
                    ? [$state['events'], $state['at'], null]
                    : $this->travelTo($state, $day['endpoint'], $day, $date, $matrix);
                if ($issue !== null) {
                    $this->keepFailure($best, $failure, $state['events'], $issue);

                    continue;
                }
                $seen = $violations = [];
                $knownCost = 0;
                $unknownCost = false;
                $this->inspectDay($snapshot, $date, $day, $events, $matrix, $seen, $violations, $knownCost, $unknownCost);
                if (! $violations && ($available === null || $knownCost <= $available)) {
                    return [$events, null];
                }
                $rank = [count(array_filter($violations, fn ($violation) => $violation['kind'] === 'infeasible')), count($violations), $knownCost];
                if ($bestComplete === null || $rank < $bestComplete['rank']) {
                    $bestComplete = ['rank' => $rank, 'events' => $events];
                }

                continue;
            }

            $choices = [];
            foreach (['visit' => $visitId, 'break' => $breakId] as $type => $id) {
                if ($id === null) {
                    continue;
                }
                $id = (string) $id;
                $item = $type === 'visit' ? $snapshot['visits'][$id] : $day['breaks'][$id];
                [$next, $issue] = $this->place($snapshot, $date, $day, $type, $id, $item, $state, $matrix);
                if ($next !== null) {
                    $choices[] = $next;
                } else {
                    $this->keepFailure($best, $failure, $state['events'], $issue);
                }
            }
            // Visit-first is the default, with bounded backtracking through other interleavings.
            array_push($pending, ...array_reverse($choices));
        }
        if ($pending) {
            $failure = $this->issue('day_state_limit', true, ['day' => $date, 'available' => $this->maxDayStates]);
        }
        if ($bestComplete !== null) {
            return [$bestComplete['events'], $pending ? $failure : null];
        }

        return [$best, $failure];
    }

    private function keepFailure(array &$best, ?array &$failure, array $events, array $issue): void
    {
        if ($failure === null || count($events) > count($best)
            || (count($events) === count($best) && $issue['kind'] === 'incomplete_data' && $failure['kind'] !== 'incomplete_data')) {
            $best = $events;
            $failure = $issue;
        }
    }

    private function place(array $snapshot, string $date, array $day, string $type, string $id, array $item, array $state, DirectedTravelMatrix $matrix): array
    {
        $context = ['day' => $date, $type => $id];
        if ($type === 'visit' && ($violation = $this->visitRestriction($snapshot, $date, $day, $id, $item)) !== null) {
            return [null, $violation];
        }
        if ($item['seconds'] === null) {
            return [null, $this->issue('unknown_visit_duration', true, $context)];
        }
        $location = $item['location'] ?? $state['location'];
        [$events, $arrival, $issue] = $this->travelTo($state, $location, $day, $date, $matrix);
        if ($issue !== null) {
            return [null, $issue + $context];
        }
        if ($type === 'visit') {
            [$start, $issue] = $this->visitStart($item, $arrival, $day['until'], $context);
            if ($issue !== null) {
                return [null, $issue];
            }
        } else {
            $start = max($arrival, $item['from']);
            if ($start + $item['seconds'] > $item['until']) {
                return [null, $this->issue('break_window', false, $context + ['required' => $item['seconds'], 'available' => max(0, $item['until'] - $start)])];
            }
        }
        if ($start > $arrival) {
            $events[] = ['type' => 'wait', 'location' => $location, 'start' => $arrival, 'end' => $start];
        }
        $end = $start + $item['seconds'];
        $events[] = ['type' => $type, 'id' => $id, 'location' => $location, 'start' => $start, 'end' => $end];

        return [[
            'visits' => $state['visits'] + (int) ($type === 'visit'),
            'breaks' => $state['breaks'] + (int) ($type === 'break'),
            'at' => $end,
            'location' => $location,
            'events' => $events,
        ], null];
    }

    private function travelTo(array $state, string $to, array $day, string $date, DirectedTravelMatrix $matrix): array
    {
        $from = $state['location'];
        $leg = $matrix->leg($from, $to, $date);
        if ($leg === null) {
            $unknown = $matrix->status($from, $to) === 'unknown';

            return [[], null, $this->issue($unknown ? 'unknown_leg' : 'unreachable_leg', $unknown, ['day' => $date, 'from' => $from, 'to' => $to])];
        }
        $duration = (int) ceil($leg['seconds']);
        $arrival = $state['at'] + $duration;
        if ($arrival > $day['until']) {
            return [[], null, $this->issue('travel_outside_day', false, ['day' => $date, 'from' => $from, 'to' => $to,
                'required' => $duration, 'available' => $day['until'] - $state['at']])];
        }
        $events = $state['events'];
        if ($from !== $to) {
            $events[] = ['type' => 'travel', 'from' => $from, 'to' => $to, 'start' => $state['at'], 'end' => $arrival];
        }

        return [$events, $arrival, null];
    }

    private function visitRestriction(array $snapshot, string $date, array $day, string $id, array $visit): ?array
    {
        if (in_array($id, $snapshot['excluded'], true)) {
            return $this->issue('excluded_visit', false, ['day' => $date, 'visit' => $id]);
        }
        if (isset($day['destination']) && $day['destination'] !== $visit['destination']) {
            return $this->issue('wrong_day_destination', false, ['day' => $date, 'visit' => $id, 'destination' => $visit['destination']]);
        }
        if ($visit['required_day'] !== null && $visit['required_day'] !== $date) {
            return $this->issue('locked_visit_date', false, ['day' => $date, 'visit' => $id, 'required' => $visit['required_day']]);
        }

        return null;
    }

    private function visitStart(array $visit, int $earliest, int $until, array $context): array
    {
        $seconds = $visit['seconds'];
        $fixed = $visit['lock']['start'] ?? null;
        if ($fixed !== null && ($fixed < $earliest || $fixed > $until - $seconds
            || (isset($visit['lock']['end']) && $visit['lock']['end'] !== $fixed + $seconds))) {
            return [null, $this->issue('locked_visit_time', false, $context + ['required' => $fixed, 'earliest' => $earliest, 'latest' => $until - $seconds])];
        }
        $earliest = $fixed ?? $earliest;
        if ($earliest > $until - $seconds) {
            return [null, $this->issue('visit_outside_day', false, $context + ['required' => $seconds, 'available' => max(0, $until - $earliest)])];
        }
        [$windows, $unknown] = $this->openingWindows($visit['hours'], $earliest, $fixed === null ? $until : $fixed + $seconds);
        foreach ($windows as [$opens, $closes]) {
            $start = max($earliest, $opens);
            if (($fixed === null || $fixed === $start) && $start + $seconds <= min($until, $closes)) {
                return [$start, null];
            }
        }

        return [null, $this->issue($unknown ? 'unknown_opening_hours' : 'opening_window', $unknown, $context + ['required' => $seconds, 'available_windows' => $windows])];
    }

    private function openingWindows(?array $hours, int $from, int $until): array
    {
        if ($hours === null) {
            return [[], true];
        }
        $zone = $hours['zone'];
        $startDay = (new DateTimeImmutable('@'.$from))->setTimezone($zone)->format('Y-m-d');
        $endDay = (new DateTimeImmutable('@'.($until - 1)))->setTimezone($zone)->format('Y-m-d');
        $windows = [];
        $unknown = false;
        for ($date = $startDay; $date <= $endDay; $date = $this->nextDate($date)) {
            $intervals = $hours['dates'][$date] ?? null;
            if ($intervals === null) {
                $unknown = true;

                continue;
            }
            if (count($intervals) > 16) {
                throw new InvalidArgumentException('Reviewed opening snapshots allow at most 16 intervals per civil day.');
            }
            $midnight = (new DateTimeImmutable($date.' 00:00:00', $zone))->getTimestamp();
            $nextMidnight = (new DateTimeImmutable($this->nextDate($date).' 00:00:00', $zone))->getTimestamp();
            foreach ($intervals as [$start, $end]) {
                if (! is_int($start) || ! is_int($end) || $end <= $start || $start < $midnight || $end > $nextMidnight) {
                    throw new InvalidArgumentException('Opening intervals must be instants within their attraction-local civil date.');
                }
                $windows[] = [$start, $end];
            }
        }
        sort($windows);
        $merged = [];
        foreach ($windows as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return [$merged, $unknown];
    }

    private function rank(array $candidate): array
    {
        $issues = $candidate['reasons'];
        $overBudget = 0;
        foreach ($issues as $issue) {
            if ($issue['code'] === 'budget_exceeded') {
                $overBudget = $issue['required'] - $issue['available'];
            }
        }

        return [
            count(array_filter($issues, fn ($issue) => $issue['kind'] === 'infeasible')),
            count($issues),
            $overBudget,
            -array_sum(array_map('count', $candidate['orders'])),
        ];
    }

    private function repairs(array $snapshot, array $candidate): Generator
    {
        $orders = $candidate['orders'];
        $priority = array_flip(array_filter(array_column($candidate['reasons'], 'visit'), 'is_string'));
        $affected = array_flip(array_filter(array_column($candidate['reasons'], 'day'), 'is_string'));
        $budgetFailure = in_array('budget_exceeded', array_column($candidate['reasons'], 'code'), true);
        $assigned = [];
        foreach ($orders as $date => $ids) {
            foreach ($ids as $id) {
                $assigned[$id] = $date;
            }
        }
        $ids = array_map('strval', array_keys($assigned + array_filter($snapshot['visits'], fn ($visit) => $visit['required'])));
        $rank = fn ($id) => [$budgetFailure && $snapshot['visits'][$id]['required'], ! isset($priority[$id]),
            ! isset($affected[$assigned[$id] ?? '']), $snapshot['visits'][$id]['utility']];
        usort($ids, fn ($a, $b) => ($rank($a) <=> $rank($b)) ?: strcmp($a, $b));
        foreach ($ids as $id) {
            $visit = $snapshot['visits'][$id];
            $origin = $assigned[$id] ?? null;
            $without = $orders;
            if ($origin !== null) {
                $without[$origin] = array_values(array_diff($orders[$origin], [$id]));
            }
            if ($budgetFailure && ! $visit['required']) {
                yield $without;
            }
            $destinations = $origin === null ? array_keys($orders) : [$origin, ...array_diff(array_keys($orders), [$origin])];
            foreach ($destinations as $date) {
                $day = $snapshot['days'][$date];
                if ($this->visitRestriction($snapshot, $date, $day, $id, $visit) !== null || count($without[$date]) >= $day['max_visits']) {
                    continue;
                }
                for ($index = 0; $index <= count($without[$date]); $index++) {
                    $proposal = $without;
                    array_splice($proposal[$date], $index, 0, [$id]);
                    if ($this->anchorOrder($proposal[$date], $day['anchors'])) {
                        yield $proposal;
                    }
                }
            }
            if (! $budgetFailure && ! $visit['required']) {
                yield $without;
            }
        }
    }

    private function anchorOrder(array $order, array $anchors): bool
    {
        return array_values(array_intersect($order, $anchors)) === array_values(array_intersect($anchors, $order));
    }

    private function validatePlan(array $snapshot, array $timeline, DirectedTravelMatrix $matrix): array
    {
        if (count($timeline) > $this->maxDays) {
            return $this->assessment([$this->issue('timeline_limit', true)], null) + ['days' => []];
        }
        $issues = $days = $seen = $coverage = [];
        $cost = 0;
        $unknownCost = false;
        foreach ($snapshot['fixed_costs_minor'] as $id => $amount) {
            $this->addCost($amount, $cost, $unknownCost, $issues, ['cost_line' => (string) $id]);
        }
        foreach (array_diff_key($timeline, $snapshot['days']) as $date => $_) {
            $issues[] = $this->issue('unexpected_date', false, ['day' => (string) $date]);
            $unknownCost = true;
        }
        $previous = null;
        foreach ($snapshot['days'] as $date => $day) {
            if (! isset($timeline[$date]) || ! is_array($timeline[$date]) || ! array_is_list($timeline[$date])) {
                $issues[] = $this->issue('missing_day_timeline', false, ['day' => $date]);
                $unknownCost = true;
                $previous = null;

                continue;
            }
            // A generated visit or break uses at most three events; allow a little editing slack.
            if (count($timeline[$date]) > 4 * ($this->maxVisitsPerDay + $this->maxBreaksPerDay) + 4) {
                $issues[] = $this->issue('day_timeline_limit', true, ['day' => $date]);
                $unknownCost = true;
                $previous = null;

                continue;
            }
            $stats = $this->inspectDay($snapshot, $date, $day, $timeline[$date], $matrix, $seen, $issues, $cost, $unknownCost);
            if ($previous !== null && $day['origin'] !== null && $previous['end_location'] !== null && $previous['end_location'] !== $day['origin']) {
                $issues[] = $this->issue('origin_discontinuity', false, ['day' => $date, 'from' => $previous['end_location'], 'to' => $day['origin']]);
                $unknownCost = true;
            }
            if ($previous !== null && $previous['end_at'] > $day['from']) {
                $issues[] = $this->issue('overlapping_days', false, ['day' => $date, 'required' => $previous['end_at'], 'available' => $day['from']]);
            }
            foreach ($stats['destinations'] as $destination) {
                $coverage[$destination] = ($coverage[$destination] ?? 0) + 1;
            }
            $days[$date] = $previous = $stats;
        }
        foreach ($snapshot['visits'] as $id => $visit) {
            if ($visit['required'] && ! isset($seen[$id])) {
                $issues[] = $this->issue('required_visit_missing', false, ['visit' => (string) $id, 'day' => $visit['required_day']]);
                $unknownCost = true;
            }
        }
        foreach ($snapshot['required_destinations'] as $destination => $minimum) {
            $actual = $coverage[$destination] ?? 0;
            if ($actual < $minimum) {
                $issues[] = $this->issue('required_destination', false, ['destination' => (string) $destination, 'required' => $minimum, 'available' => $actual]);
            }
        }
        if ($snapshot['budget_minor'] === null) {
            $issues[] = $this->issue('unknown_budget', true);
        } elseif ($cost > $snapshot['budget_minor']) {
            $issues[] = $this->issue('budget_exceeded', false, ['required' => $cost, 'available' => $snapshot['budget_minor']]);
        }

        return $this->assessment($issues, $cost, $unknownCost) + ['days' => $days];
    }

    private function inspectDay(array $snapshot, string $date, array $day, array $events, DirectedTravelMatrix $matrix, array &$seen, array &$issues, int &$cost, bool &$unknownCost): array
    {
        $cursor = $day['from'];
        $location = $day['origin'];
        $walking = $travel = $waiting = 0;
        $unknownWalking = $unknownTravel = false;
        $visitIds = $breakIds = $destinations = [];
        $context = ['day' => $date];
        if ($location === null || ($day['requires_endpoint'] && $day['endpoint'] === null)) {
            $issues[] = $this->issue('unknown_endpoint', true, $context);
            $unknownCost = true;
        }
        if (isset($snapshot['location_destinations'][$location])) {
            $destinations[$snapshot['location_destinations'][$location]] = true;
        }
        foreach ($events as $index => $event) {
            $where = $context + ['event' => $index];
            $start = $event['start'] ?? null;
            $end = $event['end'] ?? null;
            $type = $event['type'] ?? null;
            if (! is_int($start) || ! is_int($end) || $end < $start || $start < $day['from'] || $end > $day['until']) {
                $issues[] = $this->issue('event_outside_day', false, $where);
                $unknownCost = true;

                continue;
            }
            if ($start !== $cursor) {
                $issues[] = $this->issue($start < $cursor ? 'event_overlap' : 'unrecorded_wait', false, $where + ['required' => $cursor, 'available' => $start]);
            }
            $cursor = max($end, $cursor);
            if ($type === 'travel') {
                $from = $event['from'] ?? null;
                $to = $event['to'] ?? null;
                if (! is_string($from) || ! is_string($to) || $from === $to || $from !== $location) {
                    $issues[] = $this->issue('invalid_travel_connection', false, $where);
                    $unknownTravel = $unknownWalking = $unknownCost = true;

                    continue;
                }
                $where += ['from' => $from, 'to' => $to];
                $leg = $matrix->leg($from, $to, $date);
                if ($leg === null) {
                    $unknown = $matrix->status($from, $to) === 'unknown';
                    $issues[] = $this->issue($unknown ? 'unknown_leg' : 'unreachable_leg', $unknown, $where);
                    $unknownTravel = $unknownWalking = $unknownCost = true;
                    // Check the remainder at its proposed location while retaining the failed leg.
                    $location = $to;

                    continue;
                }
                $seconds = (int) ceil($leg['seconds']);
                if ($end - $start !== $seconds) {
                    $issues[] = $this->issue('travel_duration', false, $where + ['required' => $seconds, 'available' => $end - $start]);
                }
                $travel += $seconds;
                $location = $to;
                if (isset($snapshot['location_destinations'][$location])) {
                    $destinations[$snapshot['location_destinations'][$location]] = true;
                }
                $this->addCost($leg['cost_minor'] ?? null, $cost, $unknownCost, $issues, $where);
                $this->addWalking($leg['walking_meters'] ?? null, $walking, $unknownWalking, $day, $issues, $where);

                continue;
            }
            if ($location === null || ($event['location'] ?? null) !== $location) {
                $issues[] = $this->issue('event_location', false, $where + ['required' => $location, 'available' => $event['location'] ?? null]);
            }
            if ($type === 'wait') {
                if ($end === $start) {
                    $issues[] = $this->issue('empty_wait', false, $where);
                }
                $waiting += $end - $start;

                continue;
            }
            $id = $event['id'] ?? null;
            if (! is_string($id) || ($type !== 'visit' && $type !== 'break')) {
                $issues[] = $this->issue('unknown_event', false, $where);
                $unknownCost = true;

                continue;
            }
            $where[$type] = $id;
            $item = $type === 'visit' ? ($snapshot['visits'][$id] ?? null) : ($day['breaks'][$id] ?? null);
            if ($item === null) {
                $issues[] = $this->issue('unknown_'.$type, false, $where);
                $unknownCost = true;

                continue;
            }
            if (($item['location'] ?? $location) !== $location) {
                $issues[] = $this->issue('required_location', false, $where + ['required' => $item['location'], 'available' => $location]);
            }
            if ($item['seconds'] === null) {
                $issues[] = $this->issue('unknown_visit_duration', true, $where);
            } elseif ($end - $start !== $item['seconds']) {
                $issues[] = $this->issue($type.'_duration', false, $where + ['required' => $item['seconds'], 'available' => $end - $start]);
            }
            $this->addCost($item['cost_minor'], $cost, $unknownCost, $issues, $where);
            if ($type === 'break') {
                if (isset($breakIds[$id])) {
                    $issues[] = $this->issue('duplicate_break', false, $where);
                }
                $breakIds[$id] = true;
                if ($start < $item['from'] || $end > $item['until']) {
                    $issues[] = $this->issue('break_window', false, $where + ['earliest' => $item['from'], 'latest' => $item['until']]);
                }

                continue;
            }
            $visitIds[] = $id;
            if (isset($seen[$id])) {
                $issues[] = $this->issue('duplicate_visit', false, $where + ['first_day' => $seen[$id]]);
            }
            $seen[$id] = $date;
            $violation = $this->visitRestriction($snapshot, $date, $day, $id, $item);
            if ($violation !== null) {
                $issues[] = $violation;
            }
            if ((isset($item['lock']['start']) && $item['lock']['start'] !== $start) || (isset($item['lock']['end']) && $item['lock']['end'] !== $end)) {
                $issues[] = $this->issue('locked_visit_time', false, $where + ['required' => $item['lock'], 'available' => ['start' => $start, 'end' => $end]]);
            }
            if ($end > $start) {
                [$windows, $unknown] = $this->openingWindows($item['hours'], $start, $end);
                if (! array_filter($windows, fn ($window) => $window[0] <= $start && $window[1] >= $end)) {
                    $issues[] = $this->issue($unknown ? 'unknown_opening_hours' : 'opening_window', $unknown, $where + ['available_windows' => $windows]);
                }
            }
            $destinations[$item['destination']] = true;
            $this->addWalking($item['walking_meters'], $walking, $unknownWalking, $day, $issues, $where);
        }
        foreach (array_diff_key($day['breaks'], $breakIds) as $id => $_) {
            $issues[] = $this->issue('break_missing', false, $context + ['break' => (string) $id]);
            $unknownCost = true;
        }
        if (array_keys($breakIds) !== array_keys(array_intersect_key($day['breaks'], $breakIds))) {
            $issues[] = $this->issue('break_order', false, $context);
        }
        if (! $this->anchorOrder($visitIds, $day['anchors'])) {
            $issues[] = $this->issue('anchor_order', false, $context + ['required' => $day['anchors'], 'available' => $visitIds]);
        }
        if ($day['endpoint'] !== null && $location !== $day['endpoint']) {
            $issues[] = $this->issue('endpoint_missing', false, $context + ['required' => $day['endpoint'], 'available' => $location]);
            $unknownCost = true;
        }
        foreach (['visits' => count($visitIds), 'travel_seconds' => $travel, 'walking_meters' => $walking] as $field => $amount) {
            if ($day['max_'.$field] !== null && $amount > $day['max_'.$field]) {
                $issues[] = $this->issue('daily_'.$field.'_limit', false, $context + ['required' => $amount, 'available' => $day['max_'.$field]]);
            }
        }

        $covered = array_map('strval', array_keys($destinations));
        sort($covered, SORT_STRING);

        return ['end_at' => $cursor, 'end_location' => $location, 'visits' => $visitIds, 'wait_seconds' => $waiting,
            'travel_seconds' => $unknownTravel ? null : $travel, 'walking_meters' => $unknownWalking ? null : $walking, 'destinations' => $covered];
    }

    private function addCost(?int $amount, int &$cost, bool &$unknown, array &$issues, array $context): void
    {
        if ($amount === null) {
            $issues[] = $this->issue('unknown_cost', true, $context);
            $unknown = true;

            return;
        }
        if ($amount > PHP_INT_MAX - $cost) {
            throw new InvalidArgumentException('Schedule cost exceeds the supported integer range.');
        }
        $cost += $amount;
    }

    private function addWalking(?int $amount, int &$walking, bool &$unknown, array $day, array &$issues, array $context): void
    {
        if ($amount === null) {
            $unknown = true;
            if ($day['max_walking_meters'] !== null) {
                $issues[] = $this->issue('unknown_walking_distance', true, $context);
            }

            return;
        }
        if ($amount > PHP_INT_MAX - $walking) {
            throw new InvalidArgumentException('Schedule walking distance exceeds the supported integer range.');
        }
        $walking += $amount;
    }

    private function exceedsLimits(array $snapshot): bool
    {
        if (count($snapshot['days'] ?? []) > $this->maxDays || count($snapshot['visits'] ?? []) > $this->maxVisits
            || count($snapshot['fixed_costs_minor'] ?? []) > $this->maxDays + $this->maxVisits + 16
            || count($snapshot['required_destinations'] ?? []) > $this->maxDays + $this->maxVisits) {
            return true;
        }
        foreach ($snapshot['days'] ?? [] as $day) {
            if (count($day['breaks'] ?? []) > $this->maxBreaksPerDay || count($day['anchors'] ?? []) > $this->maxVisitsPerDay) {
                return true;
            }
        }

        return false;
    }

    private function prepare(array $snapshot): array
    {
        $snapshot += ['visits' => [], 'budget_minor' => null, 'fixed_costs_minor' => [], 'required_destinations' => [], 'excluded' => [], 'location_destinations' => []];
        if (empty($snapshot['days']) || ! in_array($snapshot['timezone'] ?? null, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('Scheduling requires dated days and an IANA timezone.');
        }
        $zone = new DateTimeZone($snapshot['timezone']);
        foreach (['days', 'visits', 'fixed_costs_minor', 'required_destinations'] as $key) {
            ksort($snapshot[$key], SORT_STRING);
        }
        $this->nonnegative($snapshot['budget_minor']);
        foreach ($snapshot['fixed_costs_minor'] as $cost) {
            $this->nonnegative($cost);
        }
        foreach ($snapshot['required_destinations'] as $minimum) {
            if (! is_int($minimum) || $minimum < 1) {
                throw new InvalidArgumentException('Required destination coverage must be a positive day count.');
            }
        }
        $previousDate = null;
        $anchorDates = [];
        foreach ($snapshot['days'] as $date => &$day) {
            $day += ['origin' => null, 'endpoint' => null, 'requires_endpoint' => false, 'breaks' => [], 'anchors' => [],
                'max_visits' => $this->maxVisitsPerDay, 'max_travel_seconds' => null, 'max_walking_meters' => null];
            $day['from'] = $this->instant($date, $day['start'], $zone);
            $nextDate = $this->nextDate($date);
            if ($previousDate !== null && $date !== $this->nextDate($previousDate)) {
                throw new InvalidArgumentException('Include every date in the itinerary, including rest days.');
            }
            if ($day['start'] === $day['end']) {
                throw new InvalidArgumentException('A daily window requires different start and end times.');
            }
            $day['until'] = $this->instant($day['end'] < $day['start'] ? $nextDate : $date, $day['end'], $zone);
            if ($day['until'] <= $day['from'] || $day['origin'] === '' || $day['endpoint'] === ''
                || ! is_int($day['max_visits']) || $day['max_visits'] > $this->maxVisitsPerDay) {
                throw new InvalidArgumentException('Invalid daily window, endpoint or stop limit.');
            }
            foreach (['max_visits', 'max_travel_seconds', 'max_walking_meters'] as $field) {
                $this->nonnegative($day[$field]);
            }
            foreach ($day['anchors'] as $id) {
                if (! isset($snapshot['visits'][$id]) || isset($anchorDates[$id])) {
                    throw new InvalidArgumentException('Every anchor must be a distinct visit from the snapshot.');
                }
                $anchorDates[$id] = $date;
            }
            foreach ($day['breaks'] as &$break) {
                $break += ['location' => null, 'cost_minor' => null];
                $this->nonnegative($break['cost_minor']);
                $this->duration($break['seconds']);
                if ($break['seconds'] === null || $break['location'] === '') {
                    throw new InvalidArgumentException('Every break requires a duration and a valid location or current-location rule.');
                }
                $break['from'] = $this->instant($break['earliest'] < $day['start'] && $day['end'] < $day['start'] ? $nextDate : $date, $break['earliest'], $zone);
                $break['until'] = $this->instant($break['latest'] < $day['start'] && $day['end'] < $day['start'] ? $nextDate : $date, $break['latest'], $zone);
                if ($break['from'] < $day['from'] || $break['until'] > $day['until'] || $break['until'] <= $break['from']) {
                    throw new InvalidArgumentException('Break windows must fall within the day window.');
                }
            }
            unset($break);
            $previousDate = $date;
        }
        unset($day);
        foreach ($snapshot['visits'] as $id => &$visit) {
            $visit += ['hours' => null, 'seconds' => null, 'cost_minor' => null, 'walking_meters' => null, 'mandatory' => false, 'utility' => 0, 'lock' => null];
            if ((string) $id === '' || $visit['location'] === '' || $visit['destination'] === '') {
                throw new InvalidArgumentException('Every visit must have an ID, travel location and destination.');
            }
            $this->duration($visit['seconds']);
            foreach (['cost_minor', 'walking_meters', 'utility'] as $field) {
                $this->nonnegative($visit[$field]);
            }
            if ($visit['lock'] !== null && (! isset($snapshot['days'][$visit['lock']['date'] ?? ''])
                || (isset($anchorDates[$id]) && $anchorDates[$id] !== $visit['lock']['date'])
                || (isset($visit['lock']['start']) && ! is_int($visit['lock']['start']))
                || (isset($visit['lock']['end']) && (! isset($visit['lock']['start']) || ! is_int($visit['lock']['end']))))) {
                throw new InvalidArgumentException('A locked visit requires a consistent date and valid instant bounds.');
            }
            $visit['required_day'] = $anchorDates[$id] ?? $visit['lock']['date'] ?? null;
            $visit['required'] = $visit['mandatory'] || $visit['required_day'] !== null;
            if ($visit['hours'] !== null) {
                if (! in_array($visit['hours']['timezone'] ?? null, DateTimeZone::listIdentifiers(), true)) {
                    throw new InvalidArgumentException('Reviewed hours require an IANA timezone.');
                }
                $visit['hours']['zone'] = new DateTimeZone($visit['hours']['timezone']);
            }
        }
        unset($visit);

        return $snapshot;
    }

    private function instant(string $date, string $time, DateTimeZone $zone): int
    {
        $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$date} {$time}", $zone);
        if ($local === false || $local->format('Y-m-d H:i') !== "{$date} {$time}") {
            throw new InvalidArgumentException('Invalid or nonexistent local date and time.');
        }

        return $local->getTimestamp();
    }

    private function nextDate(string $date): string
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d');
    }

    private function nonnegative(mixed $number): void
    {
        if ($number !== null && (! is_int($number) || $number < 0)) {
            throw new InvalidArgumentException('Amounts and limits must be nonnegative integers or explicitly unknown.');
        }
    }

    private function duration(mixed $seconds): void
    {
        if ($seconds !== null && (! is_int($seconds) || $seconds < 1 || $seconds > 172800)) {
            throw new InvalidArgumentException('Visit and break durations must be positive seconds, up to 48 hours.');
        }
    }

    private function issue(string $code, bool $missing = false, array $context = []): array
    {
        return ['code' => $code, 'kind' => $missing ? 'incomplete_data' : 'infeasible'] + $context;
    }

    private function assessment(array $issues, ?int $knownCost, bool $unknownCost = false): array
    {
        $status = in_array('infeasible', array_column($issues, 'kind'), true) ? 'infeasible' : ($issues ? 'incomplete_data' : 'feasible');

        return ['status' => $status, 'reasons' => $issues, 'known_cost_minor' => $knownCost,
            'total_cost_minor' => $unknownCost ? null : $knownCost];
    }
}
