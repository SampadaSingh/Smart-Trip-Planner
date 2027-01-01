<?php

namespace App\Services\Planning;

use App\Algorithms\ScheduleOptimizer;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\GeographicException;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Rebuilds the rest of the active itinerary after a reported disruption. Past days and visits already started or done
 * stay as they were. A visit reported as taking longer is the one the traveller is at: it ends when they can leave and
 * is never planned a second time. The remaining visits are ranked with Weighted Scoring, placed from where the traveller reports to
 * be, ordered with TSP 2-opt and scheduled again. The result is a proposal the traveller compares and may activate.
 */
final class ItineraryReplanning
{
    public const TYPES = [
        'delay' => 'Delay',
        'extra_visit_time' => 'A visit took longer',
        'closure' => 'Place closed or unavailable',
        'skip' => 'Skip a place',
        'weather_concern' => 'Weather concern',
        'transport_issue' => 'Transport problem',
        'other' => 'Other',
    ];

    public function __construct(private ItineraryInput $inputs, private ItineraryGenerationRuns $runs,
        private SegmentTravelMatrix $travel, private ScheduleOptimizer $scheduler, private AttractionRanker $ranker) {}

    /**
     * @param  array{type: string, date: string, time: string, minutes?: ?int, stop?: ?string, location?: ?string, note?: ?string}  $report
     * @return int the proposed itinerary version
     */
    public function propose(User $actor, Trip $trip, int $sourceId, int $revision, ?int $head, array $report): int
    {
        Gate::forUser($actor)->authorize('update', $trip);
        abort_unless($trip->input_revision === $revision, 409, 'The trip changed. Reload it and try again.');
        $source = DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('id', $sourceId)->first();
        abort_if($source === null, 404);
        abort_unless($source->status === 'active', 409, 'Only the active itinerary can be replanned.');
        $summary = json_decode($source->algorithm_summary_json, true, 512, JSON_THROW_ON_ERROR);
        abort_if(($summary['kind'] ?? null) === 'trek', 409, 'Trek plans follow their route stages and are not replanned.');
        abort_unless(($summary['input_revision'] ?? null) === $revision, 409,
            'This itinerary belongs to earlier trip settings. Generate an updated one.');
        $timeline = $summary['timeline'];
        $today = $report['date'];
        $this->check(isset($timeline[$today]), 'date', 'Choose a day of this itinerary.');

        $statuses = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $sourceId)->whereNotNull('stop.attraction_id')
            ->pluck('stop.status', 'stop.attraction_id')->mapWithKeys(fn ($status, $id) => ['place-'.$id => $status])->all();
        $started = fn (string $id) => in_array($statuses[$id] ?? 'planned', ['completed', 'in_progress'], true);
        $orders = array_map(fn ($events) => array_values(array_column(
            array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')), $timeline);
        $all = array_merge([], ...array_values($orders));

        $affected = $report['stop'] ?? null;
        $this->check($affected === null || in_array($affected, $all, true), 'stop', 'Choose a place from this itinerary.');
        $dropped = in_array($report['type'], ['closure', 'skip'], true) ? $affected : null;
        $this->check(! in_array($report['type'], ['closure', 'skip'], true) || ($dropped !== null && ! $started($dropped)),
            'stop', 'Choose a place you have not visited yet.');
        $location = $report['location'] ?? null;
        $this->check($location === null || in_array($location, $all, true), 'location', 'Choose a place from this itinerary.');
        $delay = (int) ($report['minutes'] ?? 0);

        // Staying longer means the traveller is at that place, whether or not they pressed Start.
        $here = null;
        if ($report['type'] === 'extra_visit_time') {
            $here = $affected ?? (array_search('in_progress', $statuses, true) ?: $location);
            $this->check($here !== null && in_array($here, $orders[$today], true) && ($statuses[$here] ?? 'planned') !== 'skipped',
                'stop', 'Choose the place you are at, from that day.');
            $affected = $here;
        }

        // Everything up to the last started visit of the day has happened and is kept as it was.
        $last = -1;
        foreach ($timeline[$today] as $index => $event) {
            if ($event['type'] === 'visit' && ($started($event['id']) || $event['id'] === $here)) {
                $last = $index;
            }
        }
        $frozen = array_slice($timeline[$today], 0, $last + 1);
        $kept = array_values(array_column(array_filter($frozen, fn ($event) => $event['type'] === 'visit'), 'id'));

        $remaining = [];
        foreach ($orders as $date => $ids) {
            if ($date >= $today) {
                $remaining[$date] = array_values(array_filter($ids, fn ($id) => $id !== $dropped
                    && ($statuses[$id] ?? 'planned') === 'planned' && ! in_array($id, $kept, true)));
            }
        }

        $input = $this->inputs->capture($trip, array_map(fn ($id) => (int) substr($id, 6), $all));
        $this->check($input['revision'] === $revision, 'replan', 'The trip changed. Reload it and try again.');
        foreach ($all as $id) {
            // A visit whose evidence was withdrawn can no longer be checked, so nothing is saved around it.
            $this->check(isset($input['attractions'][$id]['seconds']), 'replan',
                'A visit in this itinerary can no longer be checked. Generate an updated itinerary.');
        }
        $zone = new DateTimeZone($input['timezone']);
        $reported = (new DateTimeImmutable($today.' '.$report['time'], $zone))->getTimestamp();
        // A visit still going on ends no earlier than now, and a finished one no earlier than planned.
        $now = $frozen ? max($reported, $frozen[$last]['end']) : $reported;
        $from = (int) (ceil(($now + $delay * 60) / 60) * 60);
        // The visit the traveller is still at lasts until they leave, so the saved day shows the real stay.
        $current = $frozen[$last]['id'] ?? null;
        if ($current !== null && ($current === $here || ($here === null && ($statuses[$current] ?? null) === 'in_progress'))) {
            $frozen[$last]['end'] = $from;
            if (($statuses[$current] ?? 'planned') === 'planned' && $today <= (new DateTimeImmutable('now', $zone))->format('Y-m-d')) {
                $statuses[$current] = 'in_progress';
            }
        }
        $start = (new DateTimeImmutable('@'.$from))->setTimezone($zone);

        $days = $summary['days'];
        $day = $days[$today];
        $lastVisit = $kept ? end($kept) : null;
        $origin = $here ?? $location ?? $lastVisit ?? $day['origin'];
        $open = $start->format('Y-m-d') === $today && $start->format('H:i') < $day['end'];

        $points = array_replace($summary['points'], $input['points']);
        $vias = array_column($days, 'via');
        $needed = array_merge($all, [$origin], array_column($days, 'origin'), array_column($days, 'endpoint'),
            array_column($vias, 'from'), array_column($vias, 'to'),
            ...array_map(fn ($item) => array_column($item['breaks'] ?? [], 'location'), array_values($days)));
        $points = array_intersect_key($points, array_fill_keys(array_filter($needed), true));
        // Only the disrupted day's visits can change days, which keeps each request within the routing limit.
        $reachable = $orders;
        foreach (array_keys($remaining) as $date) {
            $reachable[$date] = array_values(array_unique([...$orders[$date], ...$remaining[$today], ...($date === $today ? [$origin] : [])]));
        }
        try {
            [$matrix, $evidence] = $this->travel->forOrders($input, $points, $days, $reachable);
        } catch (GeographicException $exception) {
            throw ValidationException::withMessages(['replan' => 'Travel times are unavailable right now: '.$exception->getMessage().' Your itinerary was not changed.']);
        }

        // What the kept part of the trip costs comes out of the budget before the rest is planned.
        $spent = 0;
        $past = array_filter($timeline, fn ($date) => $date < $today, ARRAY_FILTER_USE_KEY) + ($frozen ? [$today => $frozen] : []);
        foreach ($past as $date => $events) {
            foreach ($events as $event) {
                $spent += match ($event['type']) {
                    'visit' => (int) $input['attractions'][$event['id']]['cost_minor'],
                    'travel' => (int) ($matrix->leg($event['from'], $event['to'], $date)['cost_minor'] ?? 0),
                    default => 0,
                };
            }
        }

        // The days still to be planned. Free-time fillers of the disrupted day are dropped.
        $ahead = array_filter($days, fn ($date) => $date > $today, ARRAY_FILTER_USE_KEY);
        if ($open) {
            $breaks = [];
            $had = array_column(array_filter($frozen, fn ($event) => $event['type'] === 'break'), 'id');
            foreach ($day['breaks'] ?? [] as $key => $break) {
                if (! isset($break['kind']) && ! in_array($key, $had) && $break['latest'] > $start->format('H:i')) {
                    $break['earliest'] = max($break['earliest'], $start->format('H:i'));
                    $breaks[$key] = $break;
                }
            }
            $ahead = [$today => array_replace($day, ['origin' => $origin, 'start' => $start->format('H:i'), 'breaks' => $breaks, 'anchors' => []])] + $ahead;
        }

        $locks = $summary['locks'] ?? [];
        // A fixed time on the disrupted day no longer holds.
        foreach ($remaining[$today] as $id) {
            unset($locks[$id]);
        }
        $durations = $summary['visit_durations'] ?? [];
        $constraints = function (array $orders, array $days) use ($input, $points, $locks, $durations, $spent) {
            $visits = [];
            foreach ($orders as $date => $ids) {
                foreach ($ids as $id) {
                    $place = $input['attractions'][$id];
                    $lock = $locks[$id] ?? null;
                    $visits[$id] = ['location' => $id, 'destination' => $place['destination'],
                        'seconds' => isset($durations[$id]) ? $durations[$id] * 60 : $place['seconds'],
                        'cost_minor' => $place['cost_minor'], 'hours' => $place['hours'], 'mandatory' => $place['priority'] === 'must_visit',
                        'lock' => $lock === null ? null : ['date' => $date,
                            'start' => (new DateTimeImmutable($date.' '.$lock, new DateTimeZone($input['timezone'])))->getTimestamp()]];
                }
            }

            return ['timezone' => $input['timezone'], 'days' => $days, 'visits' => $visits,
                'budget_minor' => $input['budget_minor'] === null ? null : max(0, $input['budget_minor'] - $spent),
                'required_destinations' => [],
                'location_destinations' => array_filter(array_map(fn ($point) => $point['destination'] ?? null, $points))];
        };
        $try = function (array $orders, array $days) use ($constraints, $matrix) {
            $result = $this->scheduler->withoutRepairs()->optimize($constraints($orders, $days), $orders, $matrix);
            $asked = array_merge([], ...array_values($orders));

            return [$result['status'] === 'feasible' && ! $result['removed']
                && ! array_diff($asked, array_merge([], ...array_values($result['orders']))), $result];
        };

        $plan = array_intersect_key($remaining, $ahead);
        $moved = $open ? [] : $remaining[$today];
        if ($open) {
            $moved = $plan[$today];
            $plan[$today] = [];
        }
        $notes = [];
        $schedule = null;
        if ($ahead) {
            [$fits, $schedule] = $try($plan, $ahead);
            if (! $fits && $open) {
                $ahead[$today]['breaks'] = [];
                [$fits, $schedule] = $try($plan, $ahead);
            }
            if (! $fits && $open) {
                // Even the way back no longer fits the usual day, so the day runs later.
                $ahead[$today]['end'] = '23:59';
                [$fits, $schedule] = $try($plan, $ahead);
                $notes[] = 'Today ends later than your usual daily hours.';
            }
            $this->check($fits, 'replan', 'The rest of this trip cannot be planned from there. Choose another location or time, or generate a new itinerary.');
        }

        // Weighted Scoring decides which visits get the remaining time first.
        $places = array_intersect_key($input['attractions'], array_flip($moved));
        $ranked = array_column($this->ranker->rank($places, $input)['ranked'], 'id');
        $queue = [...array_values(array_intersect($ranked, $moved)), ...array_values(array_diff($moved, $ranked))];
        $unplaced = [];
        foreach ($queue as $id) {
            $destination = $input['attractions'][$id]['destination'];
            $placed = false;
            foreach ($ahead as $date => $item) {
                if (($item['max_visits'] ?? 0) <= count($plan[$date] ?? []) || (($item['destination'] ?? null) !== null && $item['destination'] !== $destination)) {
                    continue;
                }
                $lighter = $ahead;
                $lighter[$date]['breaks'] = array_filter($lighter[$date]['breaks'] ?? [], fn ($break) => ! isset($break['kind']));
                foreach ([$ahead, $lighter] as $trialDays) {
                    for ($position = count($plan[$date] ?? []); $position >= 0; $position--) {
                        $trial = $plan;
                        $trial[$date] ??= [];
                        array_splice($trial[$date], $position, 0, [$id]);
                        [$fits, $result] = $try($trial, $trialDays);
                        if ($fits) {
                            [$plan, $ahead, $schedule, $placed] = [$trial, $trialDays, $result, true];
                            break 3;
                        }
                    }
                }
            }
            if (! $placed) {
                $unplaced[$id] = 'It no longer fits the remaining time, opening hours or budget.';
            }
        }

        // TSP with 2-opt shortens the route of the disrupted day.
        $optimization = null;
        if ($open && count($plan[$today] ?? []) > 1) {
            $result = $this->scheduler->withoutRepairs()->optimizeDay($constraints($plan, $ahead), $plan, $today, $matrix);
            if ($result['status'] === 'feasible') {
                $optimization = ['date' => $today] + $result['optimization'];
                $schedule = $result;
            }
        }

        $validation = $ahead ? $this->scheduler->validate($constraints($schedule['orders'], $ahead), $schedule['timeline'], $matrix)
            : ['status' => 'feasible', 'reasons' => [], 'days' => [], 'total_cost_minor' => 0];
        $this->check($validation['status'] === 'feasible', 'replan', 'The revised plan did not pass the schedule check. Nothing was changed.');

        $merged = [];
        foreach ($timeline as $date => $events) {
            $merged[$date] = match (true) {
                $date < $today => $events,
                $date === $today => [...$frozen, ...($open ? $schedule['timeline'][$date] : [])],
                default => $schedule['timeline'][$date],
            };
        }
        // A day with kept visits still begins where and when it did; an untouched morning begins at the new start.
        $saved = $days;
        foreach ($ahead as $date => $item) {
            if ($date > $today) {
                $saved[$date] = $item;
            } elseif (! $frozen) {
                $saved[$date] = array_replace($item, ['breaks' => $item['breaks'] + ($day['breaks'] ?? [])]);
            } else {
                $saved[$date]['end'] = $item['end'];
            }
        }
        $saved[$today]['note'] = 'Replanned from '.($open ? $start->format('H:i') : $report['time']).' after: '.mb_strtolower(self::TYPES[$report['type']]).'.';
        $validation['total_cost_minor'] += $spent;
        $validation['days'] = array_replace($summary['validation']['days'] ?? [], $validation['days']);

        $placedIds = array_merge([], ...array_map(fn ($events) => array_column(array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id'), array_values($merged)));
        if ($dropped !== null) {
            $unplaced[$dropped] = $report['type'] === 'closure' ? 'You reported it as closed.' : 'You skipped it.';
        }
        foreach ($all as $id) {
            if (! in_array($id, $placedIds, true)) {
                $unplaced[$id] ??= 'You skipped it.';
            }
        }

        return DB::transaction(function () use ($actor, $trip, $revision, $head, $sourceId, $input, $summary, $report, $affected, $delay, $location,
            $today, $reported, $matrix, $evidence, $merged, $saved, $points, $validation, $optimization, $schedule, $unplaced, $locks, $durations, $statuses, $dropped, $notes) {
            $stopId = $affected === null ? null : DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
                ->where('day.itinerary_version_id', $sourceId)->where('stop.attraction_id', (int) substr($affected, 6))->value('stop.id');
            $disruption = DB::table('trip_disruptions')->insertGetId([
                'trip_id' => $trip->id, 'itinerary_version_id' => $sourceId, 'reported_by_user_id' => $actor->id,
                'disruption_type' => $report['type'], 'affected_stop_id' => $stopId, 'delay_minutes' => $delay ?: null,
                'reported_at' => gmdate('Y-m-d H:i:s', $reported),
                'reported_location_text' => $location === null ? null : mb_substr($input['attractions'][$location]['label'], 0, 180),
                'description' => $report['note'] ?? null,
            ]);
            $proposal = ['status' => 'succeeded', 'version_reason' => 'replan',
                'diagnostics' => ['reasons' => [], 'omissions' => [],
                    'assumptions' => ['Visits already started or done are kept. The remaining visits were scheduled again from the reported time and place.', ...$notes],
                    'coverage' => ItineraryGenerator::revisedCoverage($summary['coverage'] ?? [], $merged, $matrix),
                    'optimized_routes' => $optimization === null ? [] : [$today => $optimization], 'provider' => $matrix->source,
                    'scheduling' => $schedule === null ? [] : array_diff_key($schedule, array_flip(['timeline', 'days', 'orders', 'removed', 'optimization']))],
                'optimization' => $optimization, 'timeline' => $merged, 'validation' => $validation, 'days' => $saved, 'points' => $points,
                'matrix' => $matrix, 'matrix_evidence' => $this->travel->used($evidence, $merged),
                'stop_reasons' => $summary['stop_reasons'] ?? [], 'stays' => $summary['stays'] ?? [],
                'locks' => $locks, 'visit_durations' => $durations, 'visit_statuses' => $statuses,
                'removed_by_you' => array_values(array_unique([...($summary['removed_by_you'] ?? []), ...($dropped === null ? [] : [$dropped])])),
                'unplaced' => $unplaced,
                'replan' => ['source' => $sourceId, 'disruption' => $disruption, 'date' => $today]];

            return $this->runs->saveRevision($actor, $trip, $revision, $head, $sourceId, $input, $proposal);
        }, 3);
    }

    /**
     * The disrupted day and later ones, before and after.
     *
     * @return ?array{cost: array{float, float}, days: array<string, array{before: list<array>, after: list<array>}>, dropped: array<string, string>}
     */
    public function compare(Trip $trip, object $version): ?array
    {
        $summary = json_decode($version->algorithm_summary_json ?? '{}', true);
        $replan = $summary['replan'] ?? null;
        $source = $replan ? DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('id', $replan['source'])->first() : null;
        if ($source === null) {
            return null;
        }
        $input = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $version->id)->first()?->input_snapshot ?? [];
        $zone = new DateTimeZone($input['timezone'] ?? $trip->timezone);
        $label = fn (string $id) => $input['attractions'][$id]['label'] ?? $id;
        $visits = fn (array $events) => array_values(array_map(fn ($event) => [
            'name' => $label($event['id']),
            'from' => (new DateTimeImmutable('@'.$event['start']))->setTimezone($zone)->format('H:i'),
            'to' => (new DateTimeImmutable('@'.$event['end']))->setTimezone($zone)->format('H:i'),
        ], array_filter($events, fn ($event) => $event['type'] === 'visit')));
        $before = json_decode($source->algorithm_summary_json, true)['timeline'] ?? [];
        $days = [];
        foreach ($summary['timeline'] as $date => $events) {
            if ($date >= $replan['date']) {
                $days[$date] = ['before' => $visits($before[$date] ?? []), 'after' => $visits($events)];
            }
        }
        $dropped = [];
        foreach ($summary['unplaced'] ?? [] as $id => $reason) {
            $dropped[$label($id)] = $reason;
        }

        return ['cost' => [(float) $source->total_estimated_cost, (float) $version->total_estimated_cost], 'days' => $days, 'dropped' => $dropped];
    }

    private function check(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
