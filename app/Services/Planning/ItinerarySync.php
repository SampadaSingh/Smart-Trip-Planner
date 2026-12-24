<?php

namespace App\Services\Planning;

use App\Algorithms\ScheduleOptimizer;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\GeographicException;
use App\Services\TripLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Brings the active itinerary up to date with the trip's Saved choices: new choices are slotted in where they add the
 * least distance, withdrawn ones are taken out, and every other visit keeps its day, order and locked time.
 */
final class ItinerarySync
{
    /** Trip settings a saved plan depends on. A difference in any of them needs a full generation instead. */
    private const SETTINGS = ['trip_type', 'timezone', 'days', 'destinations', 'currency', 'budget_minor', 'budget_provided',
        'budget_flexibility', 'travelers', 'pace', 'environment', 'endpoint', 'interests'];

    private const MAX_NEW = 30;

    private const MAX_TRIES = 40;

    public function __construct(private ItineraryInput $inputs, private ItineraryGenerationRuns $runs,
        private SegmentTravelMatrix $travel, private ScheduleOptimizer $scheduler) {}

    /** The active itinerary and its inputs when only Saved choices have changed since it was made; otherwise null. */
    public function pending(Trip $trip): ?array
    {
        if (! in_array($trip->state(), TripLifecycle::EDITABLE, true) || $trip->isTrekking()) {
            return null;
        }
        $active = DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('status', 'active')->first();
        $run = $active ? GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $active->id)->first() : null;
        if ($run === null || $run->input_revision === $trip->input_revision) {
            return null;
        }
        // A plan already made or being made for these settings is the traveller's to choose.
        if (GenerationRun::where('trip_id', $trip->id)->where('input_revision', $trip->input_revision)
            ->whereIn('status', [...GenerationRun::PENDING, GenerationRun::COMPLETED])->exists()) {
            return null;
        }
        try {
            $input = $this->inputs->capture($trip);
        } catch (ValidationException) {
            return null;
        }
        $built = $run->input_snapshot;
        foreach (self::SETTINGS as $key) {
            if (($built[$key] ?? null) != ($input[$key] ?? null)) {
                return null;
            }
        }
        foreach ([['mode', 'id'], ['points', 'start'], ['points', 'finish']] as [$group, $key]) {
            if (($built[$group][$key] ?? null) != ($input[$group][$key] ?? null)) {
                return null;
            }
        }

        return compact('active', 'run', 'input');
    }

    /**
     * @return ?array{version: int, added: list<string>, removed: list<string>, unplaced: array<string, string>} null when
     *                                                                                                           there is nothing to do
     */
    public function apply(User $actor, Trip $trip, int $revision, ?int $head): ?array
    {
        Gate::forUser($actor)->authorize('update', $trip);
        abort_unless($trip->input_revision === $revision, 409, 'The trip changed. Reload it and try again.');
        $pending = $this->pending($trip);
        if ($pending === null) {
            return null;
        }
        ['active' => $active, 'run' => $run, 'input' => $input] = $pending;
        $summary = json_decode($active->algorithm_summary_json, true, 512, JSON_THROW_ON_ERROR);
        $orders = array_map(fn ($events) => array_values(array_column(
            array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')), $summary['timeline']);
        $planned = array_merge([], ...array_values($orders));
        $statuses = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $active->id)->whereNotNull('stop.attraction_id')
            ->pluck('stop.status', 'stop.attraction_id')->mapWithKeys(fn ($status, $id) => ['place-'.$id => $status])->all();
        $done = array_keys(array_filter($statuses, fn ($status) => $status !== 'planned'));

        $before = $this->selected($run->input_snapshot);
        $now = $this->selected($input);
        // Visits the traveller took out by hand stay out until they are chosen anew.
        $takenOut = ItineraryInput::stillRemoved($summary['removed_by_you'] ?? [], $run->input_snapshot, $input);
        $removed = array_values(array_diff(array_intersect($planned, array_diff($before, $now)), $done));
        $new = array_values(array_diff($now, $planned, $takenOut));
        usort($new, fn ($a, $b) => [$input['attractions'][$a]['priority'] !== 'must_visit', $input['attractions'][$a]['stop_order'] ?? PHP_INT_MAX]
            <=> [$input['attractions'][$b]['priority'] !== 'must_visit', $input['attractions'][$b]['stop_order'] ?? PHP_INT_MAX]);

        $unplaced = [];
        foreach ($new as $index => $id) {
            if ($input['attractions'][$id]['issues']) {
                $unplaced[$id] = implode(' ', $input['attractions'][$id]['issues']);
                unset($new[$index]);
            }
        }
        foreach (array_splice($new, self::MAX_NEW) as $id) {
            $unplaced[$id] = 'Too many places were saved at once to add this one.';
        }
        $orders = array_map(fn ($ids) => array_values(array_diff($ids, $removed)), $orders);
        $days = $summary['days'];
        $locks = array_diff_key($summary['locks'] ?? [], array_flip($removed));
        $durations = array_diff_key($summary['visit_durations'] ?? [], array_flip($removed));
        $today = now($input['timezone'])->toDateString();
        $open = array_keys(array_filter($days, fn ($day, $date) => $date >= $today && ($day['max_visits'] ?? 0) > 0, ARRAY_FILTER_USE_BOTH));

        $points = array_replace($summary['points'], $input['points']);
        $vias = array_column($days, 'via');
        $needed = array_merge($planned, $new, array_column($days, 'origin'), array_column($days, 'endpoint'),
            array_column($vias, 'from'), array_column($vias, 'to'),
            ...array_map(fn ($day) => array_column($day['breaks'] ?? [], 'location'), array_values($days)));
        $points = array_intersect_key($points, array_fill_keys(array_filter($needed), true));
        $reachable = $orders;
        foreach ($open as $date) {
            $reachable[$date] = array_merge($orders[$date], $new);
        }
        try {
            [$matrix, $evidence] = $this->travel->forOrders($input, $points, $days, $reachable);
        } catch (GeographicException $exception) {
            throw ValidationException::withMessages(['sync' => 'Travel times are unavailable right now: '.$exception->getMessage().' Your itinerary was not changed.']);
        }

        $covered = array_merge([], ...array_column($summary['validation']['days'] ?? [], 'destinations')) ?: array_keys($input['destinations']);
        $region = fn (string $id) => $input['attractions'][$id]['destination'] ?? null;
        $emptied = array_diff(array_map($region, $removed), array_map($region, array_merge([], ...array_values($orders))));
        $required = array_fill_keys(array_intersect(array_keys($input['destinations']), array_diff($covered, $emptied)), 1);
        $constraints = function (array $orders, array $days) use ($input, $points, $locks, $durations, $required) {
            $visits = [];
            foreach ($orders as $date => $ids) {
                foreach ($ids as $id) {
                    // A visit whose evidence was withdrawn can no longer be checked, so nothing is saved around it.
                    $place = $input['attractions'][$id] ?? null;
                    if ($place === null || ! isset($place['seconds'])) {
                        throw ValidationException::withMessages(['sync' => 'A visit in this itinerary can no longer be checked. Generate an updated itinerary.']);
                    }
                    $lock = $locks[$id] ?? null;
                    $visits[$id] = ['location' => $id, 'destination' => $place['destination'],
                        'seconds' => isset($durations[$id]) ? $durations[$id] * 60 : $place['seconds'],
                        'cost_minor' => $place['cost_minor'], 'hours' => $place['hours'], 'mandatory' => $place['priority'] === 'must_visit',
                        'lock' => $lock === null ? null : ['date' => $date,
                            'start' => (new \DateTimeImmutable($date.' '.$lock, new \DateTimeZone($input['timezone'])))->getTimestamp()]];
                }
            }

            return ['timezone' => $input['timezone'], 'days' => $days, 'visits' => $visits, 'budget_minor' => $input['budget_minor'],
                'required_destinations' => $required,
                'location_destinations' => array_filter(array_map(fn ($point) => $point['destination'] ?? null, $points))];
        };
        $try = function (array $orders, array $days) use ($constraints, $matrix) {
            $result = $this->scheduler->withoutRepairs()->optimize($constraints($orders, $days), $orders, $matrix);
            $kept = array_merge([], ...array_values($result['orders']));

            return [$result['status'] === 'feasible' && ! $result['removed'] && ! array_diff(array_merge([], ...array_values($orders)), $kept), $result];
        };
        // Free time and map suggestions only filled a day, so a place the traveller chose may replace them.
        $lighten = function (array $days, array $dates) {
            foreach ($dates as $date) {
                $days[$date]['breaks'] = array_filter($days[$date]['breaks'] ?? [], fn ($break) => ! isset($break['kind']));
            }

            return $days;
        };

        [$fits, $schedule] = $try($orders, $days);
        if (! $fits) {
            $days = $lighten($days, array_keys($days));
            [$fits, $schedule] = $try($orders, $days);
        }
        if (! $fits) {
            throw ValidationException::withMessages(['sync' => 'Your current visits no longer fit these trip settings ('
                .$this->why($schedule['reasons'][0]['code'] ?? '').') Generate an updated itinerary.']);
        }
        $added = [];
        foreach ($new as $id) {
            $candidates = $this->positions($id, $input['attractions'][$id]['destination'], $orders, $days, $open, $points, $done, $trip);
            $code = 'no_compatible_day';
            $placed = false;
            foreach ([false, true] as $light) {
                foreach (array_slice($candidates, 0, $light ? 10 : self::MAX_TRIES) as [$date, $position]) {
                    $trial = $orders;
                    array_splice($trial[$date], $position, 0, [$id]);
                    $trialDays = $light ? $lighten($days, [$date]) : $days;
                    [$fits, $result] = $try($trial, $trialDays);
                    if ($fits) {
                        [$orders, $days, $schedule, $placed] = [$trial, $trialDays, $result, true];
                        break 2;
                    }
                    $code = $code === 'no_compatible_day' ? ($result['reasons'][0]['code'] ?? $code) : $code;
                }
            }
            if ($placed) {
                $added[] = $id;
            } else {
                $unplaced[$id] = $this->why($code);
            }
        }

        $final = $constraints($orders, $days);
        $validation = $this->scheduler->validate($final, $schedule['timeline'], $matrix);
        if ($validation['status'] !== 'feasible') {
            throw ValidationException::withMessages(['sync' => $this->why($validation['reasons'][0]['code'] ?? '').' Your itinerary was not changed.']);
        }
        $kept = array_merge([], ...array_values($orders));
        $proposal = ['status' => 'succeeded', 'diagnostics' => ['reasons' => [], 'assumptions' => ['Saved choices were added to the previous itinerary and checked against hours, travel and budget.'],
            'coverage' => ItineraryGenerator::revisedCoverage($summary['coverage'] ?? [], $schedule['timeline'], $matrix),
            'provider' => $matrix->source, 'scheduling' => array_diff_key($schedule, array_flip(['timeline', 'days', 'orders', 'removed']))],
            'timeline' => $schedule['timeline'], 'validation' => $validation, 'days' => $days, 'points' => $points,
            'matrix' => $matrix, 'matrix_evidence' => $this->travel->used($evidence, $schedule['timeline']), 'version_reason' => 'replan',
            'stop_reasons' => array_intersect_key($summary['stop_reasons'] ?? [], array_flip($kept)) + array_fill_keys($added, 'You saved this place'),
            'stays' => $summary['stays'] ?? [], 'locks' => $locks, 'visit_durations' => $durations, 'visit_statuses' => $statuses,
            'unplaced' => $unplaced, 'removed_by_you' => $takenOut];
        $version = $this->runs->saveRevision($actor, $trip, $revision, $head, (int) $active->id, $input, $proposal, activate: true);

        return compact('version', 'added', 'removed', 'unplaced');
    }

    /** @return list<string> visit IDs of the places the traveller wants in this trip */
    public function selected(array $input): array
    {
        return array_keys(array_filter($input['attractions'] ?? [], fn ($place) => ($place['chosen'] ?? false)
            && $place['priority'] !== 'excluded' && $place['issues'] !== ['Saved as a preference only.']));
    }

    /**
     * Every place a new visit could go: the traveller's chosen date first, then by the extra straight-line distance.
     *
     * @return list<array{string, int}>
     */
    private function positions(string $id, string $region, array $orders, array $days, array $open, array $points, array $done, Trip $trip): array
    {
        $preferred = $trip->attractions()->whereKey((int) substr($id, 6))->first()?->pivot->visit_date;
        $preferred = $preferred === null ? null : substr((string) $preferred, 0, 10);
        $km = function (?string $from, ?string $to) use ($points) {
            if (! isset($points[$from], $points[$to])) {
                return 0.0;
            }
            [$a, $b, $c, $d] = array_map(fn ($value) => deg2rad((float) $value),
                [$points[$from]['latitude'], $points[$from]['longitude'], $points[$to]['latitude'], $points[$to]['longitude']]);

            return 12742 * asin(sqrt(sin(($c - $a) / 2) ** 2 + cos($a) * cos($c) * sin(($d - $b) / 2) ** 2));
        };
        $candidates = [];
        foreach ($open as $date) {
            // Never put a new visit ahead of one that has already happened.
            $first = 0;
            foreach ($orders[$date] as $index => $visit) {
                $first = in_array($visit, $done, true) ? $index + 1 : $first;
            }
            $near = ($days[$date]['destination'] ?? null) === $region ? 0 : 1;
            for ($position = $first; $position <= count($orders[$date]); $position++) {
                $previous = $orders[$date][$position - 1] ?? $days[$date]['origin'];
                $next = $orders[$date][$position] ?? $days[$date]['endpoint'];
                $extra = $km($previous, $id) + $km($id, $next) - $km($previous, $next);
                $candidates[] = [$date !== $preferred, $near, $extra, count($orders[$date]), $date, $position];
            }
        }
        sort($candidates);

        return array_map(fn ($row) => [$row[4], $row[5]], $candidates);
    }

    private function why(string $code): string
    {
        return match ($code) {
            'daily_visit_limit' => 'Every suitable day already has the most visits your pace allows.',
            'opening_window', 'unknown_opening_hours' => 'It does not fit its opening hours on any suitable day.',
            'budget_exceeded' => 'Adding it would exceed your trip budget.',
            'travel_outside_day', 'visit_outside_day', 'day_capacity', 'break_window', 'break_missing' => 'No suitable day has enough time left.',
            'locked_visit_time' => 'It would break a time you locked.',
            'unreachable_leg', 'unknown_leg' => 'No supported road connects it to the rest of the day.',
            default => 'No day in this itinerary has room for it.',
        };
    }
}
