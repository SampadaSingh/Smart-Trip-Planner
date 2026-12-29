<?php

namespace App\Services\Planning;

use App\Algorithms\GeographicClusterer;
use App\Algorithms\Knapsack;
use App\Algorithms\NearestNeighbor;
use App\Algorithms\ScheduleOptimizer;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;

/**
 * Builds the best feasible itinerary from a frozen trip snapshot. The local algorithms decide everything here;
 * package evidence has already been reduced to ranking hints in the snapshot. See docs/ITINERARY_GENERATION.md.
 */
final class ItineraryGenerator
{
    public const REVISION = 'complete-journey-v6';

    /** Kept with the plan as evidence; the pages no longer repeat it. */
    public const SUGGESTION_NOTE = 'Stops marked "Map suggestion" come from OpenStreetMap and are not verified. Check access, hours and fees locally.';

    private const ESTIMATED_NOTE = 'an estimated travel time because no usable road route was available';

    public function __construct(
        private AttractionRanker $ranker,
        private TripSkeleton $skeletons,
        private SegmentTravelMatrix $travel,
        private Knapsack $selector,
        private GeographicClusterer $clusterer,
        private NearestNeighbor $router,
        private ScheduleOptimizer $scheduler,
        private TrekPlanner $treks,
    ) {}

    /**
     * A trip is a journey first: getting there, eating, time at the destination and getting back. Catalog places are
     * added to that frame, so a destination without any still gets a complete plan.
     *
     * @param  ?callable(string): void  $progress  Told the name of each stage as it starts.
     */
    public function generate(array $input, ?callable $progress = null): array
    {
        $progress ??= fn (string $stage) => null;
        if (($input['kind'] ?? null) === 'trek') {
            $progress('planning_routes');

            return $this->treks->plan($input);
        }
        $diagnostics = ['reasons' => [], 'omissions' => [], 'assumptions' => $this->assumptions($input)];
        $diagnostics['coverage'] = [];

        try {
            $progress('planning_routes');
            $skeleton = $this->skeletons->build($input);
            if ($skeleton['reasons']) {
                return $this->infeasible($diagnostics, $skeleton['reasons']);
            }
            array_push($diagnostics['assumptions'], ...$skeleton['notes']);
            $transport = array_sum($skeleton['baseline']);
            if ($transport > $input['budget_minor']) {
                return $this->infeasible($diagnostics, [['code' => 'budget_exceeded', 'required' => $transport, 'available' => $input['budget_minor'],
                    'message' => 'Transport between your destinations alone costs more than the trip budget.']]);
            }
            $progress('selecting_activities');
            [$visits, $rows] = $this->visits($input, $diagnostics);
            $visits = $this->affordable($visits, $input['budget_minor'] - $transport, $diagnostics);
            $progress('scheduling');
            [$timeline, $evidence, $points, $skeleton['days']] = $this->segments($input, $skeleton, $visits, $progress, $diagnostics);
        } catch (GeographicException $exception) {
            if ($exception->status !== 422) {
                throw $exception;
            }

            return $this->infeasible($diagnostics, [['code' => 'unsupported_road_matrix']]);
        }

        $scheduled = [];
        foreach ($timeline as $events) {
            foreach ($events as $event) {
                if ($event['type'] === 'visit') {
                    $scheduled[$event['id']] = $visits[$event['id']];
                }
            }
        }

        // One final check of the whole trip, across every segment.
        $progress('validating');
        $matrix = $this->travel->matrix($evidence, $diagnostics['provider']);
        $validation = $this->scheduler->validate([
            'timezone' => $input['timezone'], 'days' => $skeleton['days'], 'visits' => $scheduled, 'budget_minor' => $input['budget_minor'],
            'required_destinations' => array_fill_keys(array_keys($input['destinations']), 1),
            'location_destinations' => array_filter(array_map(fn ($point) => $point['destination'], $points)),
        ], $timeline, $matrix);
        foreach ($validation['reasons'] as $index => $reason) {
            if ($reason['code'] === 'required_destination') {
                if (count(array_filter($skeleton['days'], fn ($day) => ! $day['rest'])) === 1) {
                    // A day trip that never reaches its destination is not a plan.
                    $region = $reason['destination'];
                    $day = current(array_filter($skeleton['days'], fn ($day) => ! $day['rest']));
                    $date = array_search($day, $skeleton['days'], true);
                    $legs = $this->travel->matrix($skeleton['evidence'], $skeleton['source']);
                    $fare = ($legs->leg($day['origin'], $region, $date)['cost_minor'] ?? 0)
                        + ($day['endpoint'] === null ? 0 : ($legs->leg($region, $day['endpoint'], $date)['cost_minor'] ?? 0));

                    return $this->infeasible($diagnostics, [$fare > $input['budget_minor']
                        ? ['code' => 'budget_exceeded', 'required' => $fare, 'available' => $input['budget_minor']]
                        : ['code' => 'no_time_at_destination', 'destination' => $region]]);
                }
                // Passed through without time for a visit: say so instead of losing the rest of the trip.
                $diagnostics['omissions'][] = ['code' => 'required_destination', 'destination' => $reason['destination']];
                unset($validation['reasons'][$index]);
            }
        }
        if (! $validation['reasons'] && $validation['total_cost_minor'] !== null) {
            $validation['status'] = 'feasible';
        }
        if ($validation['status'] !== 'feasible') {
            return $this->infeasible($diagnostics, array_values($validation['reasons']));
        }
        foreach ($diagnostics['optimized_routes'] as $date => $_) {
            // Free time added later can change the travel of a day, so record what the accepted timetable takes.
            $diagnostics['optimized_routes'][$date]['scheduled_travel_seconds'] = $validation['days'][$date]['travel_seconds'];
        }
        $this->explain($timeline, $matrix, $input, $diagnostics);
        $diagnostics['coverage'] = $this->coverage($input, $timeline, $matrix, $scheduled, $skeleton['days']);
        array_unshift($diagnostics['coverage']['notes'], ...$skeleton['warnings']);

        $reasons = [];
        foreach (array_keys($scheduled) as $id) {
            $reasons[$id] = $this->ranker->reason($input['attractions'][$id], $rows[$id], $input);
            $replaced = $diagnostics['replacements'][$id] ?? null;
            if ($replaced !== null && $visits[$replaced]['tier'] >= 2) {
                $reasons[$id] .= ' · Nearby alternative to '.$input['attractions'][$replaced]['label'];
            }
        }

        return ['status' => 'succeeded', 'diagnostics' => $diagnostics, 'timeline' => $timeline, 'validation' => $validation,
            'days' => $skeleton['days'], 'points' => $points, 'matrix' => $matrix, 'matrix_evidence' => $evidence,
            'stop_reasons' => $reasons, 'removed_by_you' => $input['removed_by_you'] ?? [], 'stays' => $input['package_evidence']['stays'] ?? []];
    }

    private function assumptions(array $input): array
    {
        $assumptions = [
            'The whole-party budget caps reviewed admission fees and transport estimates. Meals, lodging, permits, and personal spending are outside this estimate.',
            'Transport estimates use the effective regional rate for each itinerary day. Cross-destination legs and user-entered endpoints use a global rate. Vehicle prices cover one vehicle up to the configured capacity; confirm actual capacity and prices before travel.',
            ($input['mode']['profile'] ?? null) === null
                ? 'Travel distance is straight-line distance multiplied by the configured mode factor; time uses its configured average speed. No path, transit service, traffic or route geometry is verified.'
                : 'Driving routes use directed OSRM road distances and times. Drives between towns are planned at no more than '.config('planner.journey.max_average_kph').' km/h on average. Traffic, parking and walking at attractions are outside this estimate.',
            'Overnight stays are planned from the centre of each destination. Arrange lodging independently. Flexible budgets still use the entered amount as a cap.',
            'The generator searches within fixed limits. A different set of places, dates, or route endpoints may produce a better plan.',
        ];
        if (collect($input['attractions'])->contains(fn ($place) => ! $place['issues'] && ! empty($place['provisional']))) {
            $assumptions[] = 'Some attractions are provisional: some of their details are not confirmed, so visit length, opening hours or entry fees may be typical estimates. Each affected stop says what was assumed.';
        }
        if (array_filter($input['package_evidence']['places'] ?? [])) {
            $assumptions[] = 'Published itineraries slightly raised the ranking of places they often include. Your interests, dates, hours, budget and travel times decided the plan.';
        }

        return [...($input['notes'] ?? []), ...$assumptions];
    }

    /** Usable places in ranked order, and their ranking rows. Everything else becomes an explained omission. */
    private function visits(array $input, array &$diagnostics): array
    {
        foreach ($input['catalog_summary'] ?? [] as $destination => $summary) {
            // Without a single candidate there is nothing to explain place by place; coverage() tells the traveller.
            if ($summary['missing'] && ! collect($input['attractions'])->contains(fn ($place) => ! $place['issues'] && $place['destination'] === $destination)) {
                $diagnostics['omissions'][] = ['code' => 'catalog_evidence', 'destination' => $destination,
                    'message' => trim('No suitable reviewed attraction is available in the bounded destination catalog. '.implode(' ', $summary['missing']))];
            }
        }
        foreach (array_intersect($input['removed_by_you'] ?? [], array_keys($input['attractions'])) as $id) {
            $diagnostics['omissions'][] = ['code' => 'removed_by_you', 'visit' => $id];
            unset($input['attractions'][$id]);
        }
        foreach ($input['attractions'] as $id => $place) {
            if ($place['issues']) {
                $diagnostics['omissions'][] = ['code' => 'catalog_evidence', 'visit' => $id, 'message' => implode(' ', $place['issues']),
                    'must_visit' => $place['priority'] === 'must_visit'];
            }
        }
        $diagnostics['scoring'] = $ranking = $this->ranker->rank($input['attractions'], $input);
        $visits = $rows = [];
        foreach ($ranking['ranked'] as $row) {
            $id = $row['id'];
            $place = $input['attractions'][$id];
            $rows[$id] = $row;
            $visits[$id] = array_intersect_key($place, array_flip(['destination', 'seconds', 'cost_minor', 'hours'])) + [
                'location' => $id, 'mandatory' => $place['priority'] === 'must_visit', 'utility' => $row['utility'], 'tier' => $row['tier'],
                'latitude' => (float) $input['points'][$id]['latitude'], 'longitude' => (float) $input['points'][$id]['longitude'],
            ];
        }

        return [$visits, $rows];
    }

    /** Must-visit admissions are reserved first. One that the budget cannot hold is left out with the exact amounts. */
    private function affordable(array $visits, int $budget, array &$diagnostics): array
    {
        foreach ($visits as $id => $visit) {
            if (! $visit['mandatory']) {
                continue;
            }
            if ($visit['cost_minor'] > $budget) {
                $diagnostics['omissions'][] = ['code' => 'must_visit_budget', 'visit' => $id, 'must_visit' => true,
                    'required' => $visit['cost_minor'], 'available' => $budget];
                unset($visits[$id]);

                continue;
            }
            $budget -= $visit['cost_minor'];
        }

        return $visits;
    }

    /** Schedule each segment with its own matrix, passing unplaced visits on to later days in the same destination. */
    private function segments(array $input, array $skeleton, array $visits, callable $progress, array &$diagnostics): array
    {
        ['segments' => $segments, 'baseline' => $baseline, 'days' => $days, 'points' => $points] = $skeleton;
        $pending = $this->distribute($segments, $days, $visits);
        $reserved = [];
        foreach ($segments as $index => $segment) {
            $reserved[$index] = array_sum(array_intersect_key($baseline, array_flip($segment['dates'])))
                + array_sum(array_map(fn ($id) => $visits[$id]['mandatory'] ? $visits[$id]['cost_minor'] : 0, $pending[$index]));
        }
        $openDays = fn (array $segment) => count(array_filter($segment['dates'], fn ($date) => $days[$date]['max_visits'] > 0));
        $usualOrder = [];
        foreach ($input['package_evidence']['order'] ?? [] as $id => $position) {
            $usualOrder['place-'.$id] = $position;
        }
        $left = $input['budget_minor'];
        $checks = (int) config('planner.max_schedule_checks');
        $timeline = [];
        $freeTime = new FreeTimePlanner($this->scheduler);
        $evidence = $this->travel->merge([], []);
        $unplaced = [];
        $diagnostics += ['selection' => [], 'grouping' => [], 'initial_routes' => [], 'optimized_routes' => [], 'replacements' => [], 'segments' => []];
        foreach ($segments as $index => $segment) {
            // Long trips take longer; each segment shows the worker is alive.
            $progress('scheduling');
            $segmentDays = array_intersect_key($days, array_flip($segment['dates']));
            $ids = $this->capped($pending[$index], $segmentDays, $visits, $unplaced);
            $candidates = array_intersect_key($visits, array_flip($ids));
            $future = array_sum(array_slice($reserved, $index + 1));
            $free = max(0, $left - $future - $reserved[$index]);
            $openLeft = array_sum(array_map($openDays, array_slice($segments, $index)));
            $share = $openLeft > 0 ? intdiv($free * $openDays($segment), $openLeft) : 0;

            $ends = array_merge(array_column($segmentDays, 'origin'), array_filter(array_column($segmentDays, 'endpoint')), [$segment['destination']]);
            $local = [];
            if (array_diff_key($candidates, $skeleton['evidence'])) {
                [$local, $source] = $this->travel->legs($input, array_intersect_key($points, array_flip([...$ends, ...$ids])), $segmentDays);
                $skeleton['source'] = $this->travel->source($skeleton['source'], $source);
            }
            $legs = $this->travel->merge($local, $skeleton['evidence']);
            $matrix = $this->travel->matrix($legs, $skeleton['source']);

            $schedule = new SegmentSchedule($this->scheduler, $matrix, $input['timezone'], $segmentDays, $candidates,
                $reserved[$index] + $share, $left - $future, $checks);
            $schedule->plan($this->propose($candidates, $segmentDays, $share, $points, $matrix, $diagnostics));
            $diagnostics['optimized_routes'] += $schedule->improve(new TwoOpt, $usualOrder);
            $checks = max(0, $checks - $schedule->checks);
            $before = $schedule->cost();
            [$part, $legs, $points, $days] = $this->freeTime($freeTime, $input, $segment, $segmentDays, $schedule, $candidates, $legs,
                $skeleton['source'], $points, $days, $left - $future);
            $left -= $before + array_sum($part['added']);
            $diagnostics['replacements'] += $schedule->replacements;
            $diagnostics['segments'][] = ['destination' => $segment['destination'], 'from' => $segment['dates'][0], 'to' => end($segment['dates']),
                'matrix_points' => count(array_unique([...$ends, ...$ids])), 'candidates' => count($ids),
                'visits' => count(array_merge(...array_values($schedule->orders))), 'moved' => $schedule->moved, 'schedule_checks' => $schedule->checks];

            $part = $part['events'];
            $timeline += $part;
            $evidence = $this->travel->merge($evidence, $this->travel->used($legs, $part));
            $next = ($segments[$index + 1]['destination'] ?? null) === $segment['destination'] ? $index + 1 : null;
            foreach ($schedule->rejected as $id => $issue) {
                $unplaced[$id] = $issue;
            }
            foreach (array_keys($unplaced) as $id) {
                if ($next !== null && $visits[$id]['destination'] === $segment['destination'] && ! in_array($id, $pending[$next], true)) {
                    $pending[$next][] = $id;
                    $reserved[$next] += $visits[$id]['mandatory'] ? $visits[$id]['cost_minor'] : 0;
                }
            }
            if ($next !== null) {
                // Keep ranked order, so carried-over must-visits come before new optional places.
                $pending[$next] = array_values(array_intersect(array_keys($visits), $pending[$next]));
            }
        }
        ksort($timeline);
        $placed = [];
        foreach ($timeline as $events) {
            foreach ($events as $event) {
                $placed[$event['id'] ?? ''] = true;
            }
        }
        foreach (array_diff_key($unplaced, $placed) as $id => $issue) {
            $diagnostics['omissions'][] = ['visit' => $id, 'must_visit' => $visits[$id]['mandatory']] + $issue;
        }
        usort($diagnostics['omissions'], fn ($a, $b) => ($b['must_visit'] ?? false) <=> ($a['must_visit'] ?? false));
        $diagnostics['provider'] = $skeleton['source'];
        $diagnostics['scheduling'] = ['status' => 'feasible', 'segments' => $diagnostics['segments']];

        return [$timeline, $evidence, $points, $days];
    }

    /**
     * Fill the days that catalog places left thin with exploration time, meals and map suggestions.
     *
     * @return array{array{events: array<string, list<array>>, added: array<string, int>}, array, array, array}
     */
    private function freeTime(FreeTimePlanner $planner, array $input, array $segment, array $segmentDays, SegmentSchedule $schedule, array $visits,
        array $legs, array $source, array $points, array $days, int $limit): array
    {
        $part = ['events' => array_map(fn ($result) => $result['events'], $schedule->results), 'added' => []];
        $region = $segment['destination'];
        $thin = array_filter($segmentDays, fn ($day, $date) => $planner->needs($day, count($schedule->orders[$date]), $input['pace'] ?? 'balanced'), ARRAY_FILTER_USE_BOTH);
        if (! $thin) {
            return [$part, $legs, $points, $days];
        }
        $sights = $needed = [];
        foreach ($thin as $date => $day) {
            array_push($needed, $day['origin'], ...array_filter([$day['endpoint']]), ...$schedule->orders[$date]);
        }
        $needed = array_unique([$region, ...$needed]);
        $room = max(0, min((int) config('geographic.max_matrix_points') - count($needed), 4 * count($thin)));
        foreach (array_slice($planner->unused($input['surroundings'][$region]['sights'] ?? []), 0, $room) as $sight) {
            $sights['sight-'.$sight['id']] = array_intersect_key($sight, array_flip(['label', 'latitude', 'longitude'])) + ['destination' => $region];
        }
        if (array_filter($thin, fn ($day) => $day['max_visits'] > 0) && $sights) {
            try {
                [$more] = $this->travel->legs($input, array_intersect_key($points, array_flip($needed)) + $sights, $segmentDays);
                $legs = $this->travel->merge($legs, $more);
                $points += $sights;
            } catch (GeographicException) {
                // Suggestions are optional. The day still gets time in the centre, whose routes are known.
                $sights = [];
            }
        }
        $matrix = $this->travel->matrix($legs, $source);
        $total = $schedule->cost();
        foreach ($thin as $date => $day) {
            $cost = $schedule->results[$date]['cost'];
            [$filled, $result] = $planner->fill($date, $day, $schedule->orders[$date], $visits, $sights, $matrix, $input, max($cost, $limit - $total + $cost));
            if ($result === null) {
                continue;
            }
            $days[$date] = $filled;
            $part['events'][$date] = $result['timeline'][$date];
            $part['added'][$date] = $result['total_cost_minor'] - $cost;
            $total += $part['added'][$date];
        }

        return [$part, $legs, $points, $days];
    }

    /**
     * Deal the ranked places of a destination over its segments, so a long stay has good places throughout.
     * A place that opens on few dates goes to a segment where it is open.
     */
    private function distribute(array $segments, array $days, array $visits): array
    {
        $pending = array_fill(0, count($segments), []);
        $turn = [];
        foreach ($visits as $id => $visit) {
            $options = array_keys(array_filter($segments, fn ($segment) => $segment['destination'] === $visit['destination']
                && array_filter($segment['dates'], fn ($date) => $days[$date]['max_visits'] > 0)))
                ?: array_keys(array_filter($segments, fn ($segment) => $segment['destination'] === $visit['destination']));
            if (! $options) {
                continue;
            }
            $open = array_values(array_filter($options, fn ($index) => array_filter($segments[$index]['dates'],
                fn ($date) => $days[$date]['max_visits'] > 0 && ! empty($visit['hours']['dates'][$date]))));
            $options = $open ?: $options;
            $next = $turn[$visit['destination']] = ($turn[$visit['destination']] ?? -1) + 1;
            $pending[$options[$next % count($options)]][] = $id;
        }

        return $pending;
    }

    /** Keep one segment inside the routing limit. Must-visits lead the ranked list, so optional places drop out first. */
    private function capped(array $ids, array $days, array $visits, array &$unplaced): array
    {
        $slots = min(57, (int) config('geographic.max_matrix_points') - 3);
        foreach (array_splice($ids, max(0, $slots)) as $id) {
            $unplaced[$id] = ['code' => 'segment_capacity'];
        }
        if (! array_filter($days, fn ($day) => $day['max_visits'] > 0)) {
            foreach ($ids as $id) {
                $unplaced[$id] = ['code' => 'no_compatible_day'];
            }

            return [];
        }

        return $ids;
    }

    /** First proposal: budget selection, then geographic day groups, then a nearest-neighbour order per day. */
    private function propose(array $visits, array $days, int $budget, array $points, DirectedTravelMatrix $matrix, array &$diagnostics): array
    {
        if (! $visits) {
            return [];
        }
        $items = array_map(fn ($visit) => array_intersect_key($visit, array_flip(['cost_minor', 'utility'])),
            array_filter($visits, fn ($visit) => ! $visit['mandatory']));
        $diagnostics['selection'][] = $selection = $this->selector->select($items, min($budget, 100_000_000), []);
        $affordable = $selection['status'] === 'selected' ? array_flip($selection['selected_ids']) : $items;
        $capacity = array_sum(array_column($days, 'max_visits'));
        $groups = [];
        foreach ($visits as $id => $visit) {
            if (count($groups) < $capacity && ($visit['mandatory'] || isset($affordable[$id]))) {
                $groups[$id] = array_diff_key($visit, ['hours' => true]) + ['visit_seconds' => $visit['seconds']];
            }
        }
        $open = count(array_filter($days, fn ($day) => $day['max_visits'] > 0 && ! $day['transfer'])) ?: 1;
        $even = (int) ceil(count($groups) / $open);
        $groupDays = [];
        foreach ($days as $date => $day) {
            $minutes = fn (string $time) => 60 * (int) substr($time, 0, 2) + (int) substr($time, 3, 2);
            $length = $minutes($day['end']) - $minutes($day['start']);
            $groupDays[$date] = [
                'start' => $day['origin'], 'end' => $day['endpoint'],
                'capacity_seconds' => max(0, 60 * ($length < 0 ? $length + 1440 : $length) - array_sum(array_column($day['breaks'], 'seconds'))),
                'max_visits' => min($day['max_visits'], $even), 'destination' => $day['destination'],
                'start_destination' => $points[$day['origin']]['destination'], 'end_destination' => $points[$day['endpoint'] ?? '']['destination'] ?? null,
            ];
        }
        $diagnostics['grouping'][] = $grouping = $this->clusterer->group($groups, $groupDays, $matrix);
        $orders = [];
        foreach ($grouping['groups'] as $date => $group) {
            $locations = array_map(fn ($id) => $visits[$id]['location'], array_combine($group['order'], $group['order']));
            $diagnostics['initial_routes'][$date] = $route = $this->router->order($locations, $matrix, $days[$date]['origin'], $days[$date]['endpoint']);
            $orders[$date] = $route['status'] === 'complete' ? $route['order'] : $group['order'];
        }

        return $orders;
    }

    /**
     * How complete the information behind a plan is, for the notice above it. Level 1 has catalog places everywhere,
     * 2 is thin somewhere, 3 has none at all, and 4 had to estimate a main route.
     */
    private function coverage(array $input, array $timeline, DirectedTravelMatrix $matrix, array $scheduled, array $days): array
    {
        $covered = array_flip(array_column($scheduled, 'destination'));
        $thin = array_values(array_map(fn ($region) => $region['label'], array_diff_key($input['destinations'], $covered)));
        $suggested = array_filter(array_merge([], ...array_values(array_column($days, 'breaks'))), fn ($break) => ($break['kind'] ?? null) === 'sight');
        $estimated = self::estimatedJourneys($timeline, $matrix);
        $notes = [];
        if ($thin) {
            $notes[] = 'We have few reviewed places for '.implode(', ', $thin).', so this plan covers the journey, meals and time to explore.';
        }
        if ($suggested) {
            $notes[] = self::SUGGESTION_NOTE;
        }
        if ($estimated > 0) {
            $notes[] = self::estimatedNote($estimated);
        }

        return ['level' => $estimated > 0 ? 4 : (! $scheduled ? 3 : ($thin || $suggested ? 2 : 1)), 'notes' => $notes];
    }

    /** The notice above a plan after its visits changed: other notes stay, the count of estimated journeys is taken again. */
    public static function revisedCoverage(array $coverage, array $timeline, DirectedTravelMatrix $matrix): array
    {
        $notes = array_values(array_filter($coverage['notes'] ?? [], fn ($note) => ! str_contains($note, self::ESTIMATED_NOTE)));
        $estimated = self::estimatedJourneys($timeline, $matrix);

        return ['notes' => $estimated > 0 ? [...$notes, self::estimatedNote($estimated)] : $notes] + $coverage;
    }

    /** Journeys estimated because the road provider had no usable route, not those of a mode that is always estimated. */
    private static function estimatedJourneys(array $timeline, DirectedTravelMatrix $matrix): int
    {
        $estimated = 0;
        foreach ($timeline as $date => $events) {
            foreach ($events as $event) {
                $estimated += (int) ($event['type'] === 'travel' && ! empty($matrix->leg($event['from'], $event['to'], $date)['estimated']));
            }
        }

        return $estimated;
    }

    private static function estimatedNote(int $count): string
    {
        return $count.($count === 1 ? ' journey uses' : ' journeys use').' '.self::ESTIMATED_NOTE.'. Allow extra time.';
    }

    /** Tell the traveller about unpriced legs and days left free. */
    private function explain(array $timeline, DirectedTravelMatrix $matrix, array $input, array &$diagnostics): void
    {
        $unpriced = $free = 0;
        foreach ($timeline as $date => $events) {
            foreach ($events as $event) {
                $unpriced += (int) ($event['type'] === 'travel' && ! empty($matrix->leg($event['from'], $event['to'], $date)['unpriced']));
            }
            $free += (int) (! $input['days'][$date]['rest'] && ! array_filter($events, fn ($event) => $event['type'] === 'break' && $event['id'] !== 'rest') && ! in_array('visit', array_column($events, 'type'), true)
                && ! in_array('travel', array_column($events, 'type'), true));
        }
        if ($unpriced > 0) {
            $diagnostics['assumptions'][] = $unpriced.($unpriced === 1 ? ' journey is' : ' journeys are')
                .' marked "Not priced": no usable reviewed fare matches the date, party size or budget currency. '
                .'The plan keeps them, but the estimated total does not include their cost.';
        }
        if ($free > 0) {
            $diagnostics['assumptions'][] = $free.($free === 1 ? ' day is' : ' days are').' free: no more suitable places fit your settings.';
        }
    }

    private function infeasible(array $diagnostics, array $reasons): array
    {
        return ['status' => 'infeasible', 'diagnostics' => array_replace($diagnostics, ['reasons' => $reasons])];
    }
}
