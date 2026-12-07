<?php

namespace App\Services\Planning;

use App\Algorithms\GeographicClusterer;
use App\Algorithms\Knapsack;
use App\Algorithms\NearestNeighbor;
use App\Algorithms\PreferenceScorer;
use App\Algorithms\ScheduleOptimizer;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;
use DateTimeImmutable;
use DateTimeZone;

final class ItineraryGenerator
{
    public const REVISION = 'transport-estimates-v3';

    public function __construct(
        private ItineraryRoadFares $fares,
        private PreferenceScorer $scorer,
        private Knapsack $selector,
        private GeographicClusterer $clusterer,
        private NearestNeighbor $router,
        private ScheduleOptimizer $scheduler,
        private TrekPlanner $treks,
    ) {}

    public function generate(array $input): array
    {
        if (($input['kind'] ?? null) === 'trek') {
            return $this->treks->plan($input);
        }
        $diagnostics = ['reasons' => [], 'omissions' => [], 'assumptions' => [
            'The whole-party budget caps reviewed admission fees and transport estimates. Meals, lodging, permits, and personal spending are outside this estimate.',
            'Transport estimates use the effective regional rate for each itinerary day. Cross-destination legs and user-entered endpoints use a global rate. Vehicle prices cover one vehicle up to the configured capacity; confirm actual capacity and prices before travel.',
            ($input['mode']['profile'] ?? null) === null
                ? 'Travel distance is straight-line distance multiplied by the configured mode factor; time uses its configured average speed. No path, transit service, traffic or route geometry is verified.'
                : 'Driving routes use directed OSRM road distances and times. Traffic, parking and walking at attractions are outside this estimate.',
            'Overnight routing points use destination coordinates. Arrange lodging independently. Flexible budgets still use the entered amount as a cap.',
            'The generator searches within fixed limits. A different set of places, dates, or route endpoints may produce a feasible plan.',
        ]];
        $visits = [];
        foreach ($input['catalog_summary'] ?? [] as $destination => $summary) {
            $hasCandidate = collect($input['attractions'])->contains(fn ($place) => ! $place['issues'] && $place['destination'] === $destination);
            if (! $hasCandidate) {
                $diagnostics['reasons'][] = ['code' => 'catalog_evidence', 'destination' => $destination,
                    'message' => 'No suitable reviewed attraction is available in the bounded destination catalog. '.implode(' ', $summary['missing'])];
            }
        }
        if (collect($input['attractions'])->contains(fn ($place) => ! $place['issues'] && ! empty($place['provisional']))) {
            $diagnostics['assumptions'][] = 'Some attractions are provisional: they are not yet reviewed, so visit length, opening hours or entry fees may be typical estimates. Each affected stop says what was assumed.';
        }
        foreach ($input['attractions'] as $id => $place) {
            $mandatory = $place['priority'] === 'must_visit';
            if ($place['issues']) {
                $diagnostics[$mandatory ? 'reasons' : 'omissions'][] = [
                    'code' => 'catalog_evidence', 'visit' => $id, 'message' => implode(' ', $place['issues']),
                ];

                continue;
            }
            $visits[$id] = array_intersect_key($place, array_flip(['destination', 'seconds', 'cost_minor', 'hours']))
                + ['location' => $id, 'mandatory' => $mandatory];
        }
        if ($diagnostics['reasons'] || ! $visits) {
            $diagnostics['reasons'] = $diagnostics['reasons'] ?: [['code' => 'no_eligible_places']];

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }

        $points = $input['points'];
        [$days, $groupDays, $issue] = $this->days($input, $points);
        if ($issue !== null) {
            $diagnostics['reasons'][] = $issue;

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }
        try {
            [$matrix, $matrixEvidence] = $this->fares->matrix($input, $points, $days);
        } catch (GeographicException $exception) {
            if ($exception->status !== 422) {
                throw $exception;
            }
            $diagnostics['reasons'][] = ['code' => 'unsupported_road_matrix'];

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }
        $diagnostics['provider'] = $matrix->source;
        $diagnostics['scoring'] = $ranking = $this->rankCandidates($input['attractions'], $input);
        if ($ranking['status'] !== 'ranked') {
            $diagnostics['reasons'][] = ['code' => $ranking['reason']];

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }

        $items = $reserve = [];
        foreach ($ranking['ranked'] as $rank) {
            $id = $rank['id'];
            $visits[$id]['utility'] = max(1, (int) round(1000 * ($rank['score'] ?? 0)));
            if ($visits[$id]['mandatory']) {
                $reserve[$id] = $visits[$id]['cost_minor'];
                $reserve['arrival-'.$id] = $this->minimumInboundFare($id, $matrixEvidence);
            } else {
                $items[$id] = array_intersect_key($visits[$id], array_flip(['cost_minor', 'utility']));
            }
        }
        if ($input['endpoint'] !== null) {
            $reserve['final-arrival'] = $this->minimumInboundFare($input['endpoint'], $matrixEvidence);
        }
        $diagnostics['selection'] = $selection = $this->selector->select($items, $input['budget_minor'], $reserve);
        if ($selection['status'] !== 'selected') {
            $diagnostics['reasons'][] = ['code' => $selection['reason']];

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }
        $groups = [];
        foreach ($visits as $id => $visit) {
            if (! $visit['mandatory'] && ! in_array($id, $selection['selected_ids'], true)) {
                $diagnostics['omissions'][] = ['code' => 'optional_budget', 'visit' => $id];
                unset($visits[$id]);

                continue;
            }
            $groups[$id] = $visit + [
                'latitude' => (float) $points[$id]['latitude'], 'longitude' => (float) $points[$id]['longitude'],
                'visit_seconds' => $visit['seconds'],
            ];
        }
        $required = array_fill_keys(array_keys($input['destinations']), 1);
        $diagnostics['grouping'] = $grouping = $this->clusterer->group($groups, $groupDays, $matrix, $required);
        foreach ($grouping['unassigned'] as $reason) {
            if (! $reason['mandatory']) {
                $diagnostics['omissions'][] = $reason;
            }
        }
        $orders = [];
        foreach ($grouping['groups'] as $date => $group) {
            $locations = array_map(fn ($id) => $visits[$id]['location'], array_combine($group['order'], $group['order']));
            $route = $this->router->order($locations, $matrix, $days[$date]['origin'], $days[$date]['endpoint']);
            $diagnostics['initial_routes'][$date] = $route;
            $orders[$date] = $route['status'] === 'complete' ? $route['order'] : $group['order'];
        }
        $constraints = [
            'timezone' => $input['timezone'], 'days' => $days, 'visits' => $visits,
            'budget_minor' => $input['budget_minor'], 'required_destinations' => $required,
            'location_destinations' => array_filter(array_map(fn ($point) => $point['destination'], $points)),
        ];
        $schedule = $this->scheduler->optimize($constraints, $orders, $matrix);
        foreach ($schedule['removed'] as $removed) {
            $diagnostics['omissions'][] = ['code' => 'schedule_repair', 'visit' => $removed['visit']];
        }
        $diagnostics['scheduling'] = array_diff_key($schedule, array_flip(['timeline', 'days', 'orders', 'removed']));
        if ($schedule['status'] !== 'feasible') {
            $diagnostics['reasons'] = array_merge($schedule['reasons'], $grouping['reasons']);

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }
        [$timeline, $validation] = $this->improveAndValidate($constraints, $schedule, $matrix, $diagnostics);
        if ($validation['status'] !== 'feasible' || ! array_filter($schedule['orders'])) {
            $diagnostics['reasons'] = $validation['reasons'] ?: [['code' => 'no_scheduled_visits']];

            return ['status' => 'infeasible', 'diagnostics' => $diagnostics];
        }
        $scheduled = array_merge(...array_values($schedule['orders']));
        $diagnostics['omissions'] = array_values(array_filter($diagnostics['omissions'], fn ($entry) => ! in_array($entry['visit'], $scheduled, true)));

        return ['status' => 'succeeded', 'diagnostics' => $diagnostics, 'timeline' => $timeline, 'validation' => $validation,
            'days' => $days, 'points' => $points, 'matrix' => $matrix, 'matrix_evidence' => $matrixEvidence];
    }

    private function days(array $input, array &$points): array
    {
        $regions = array_keys($input['destinations']);
        $available = array_keys(array_filter($input['days'], fn ($day) => ! $day['rest']));
        $lastPlanning = end($available);
        $lastDate = array_key_last($input['days']);
        $maxVisits = match ($input['pace']) {
            'relaxed' => 3,
            'packed' => 8,
            default => 5,
        };
        $regionByDay = [];
        foreach ($available as $index => $date) {
            $regionByDay[$date] = $regions[intdiv($index * count($regions), count($available))];
        }

        $zone = new DateTimeZone($input['timezone']);
        $days = $groupDays = [];
        $origin = 'start';
        foreach ($input['days'] as $date => $day) {
            $region = $regionByDay[$date] ?? null;
            $endpoint = $origin;
            if ($region !== null) {
                $endpoint = $date === $lastPlanning && ($input['endpoint'] !== null || $date === $lastDate)
                    ? $input['endpoint'] : $region;
                if ($endpoint === $region) {
                    $point = $input['destinations'][$region];
                    if ($point['latitude'] === null || $point['longitude'] === null) {
                        return [[], [], ['code' => 'overnight_coordinates', 'destination' => $region]];
                    }
                    $points[$region] = array_replace($point, ['label' => $point['label'].' overnight routing point', 'destination' => $region]);
                }
            }
            $start = new DateTimeImmutable($date.' '.$day['start'], $zone);
            $end = new DateTimeImmutable($date.' '.$day['end'], $zone);
            if ($day['end'] < $day['start']) {
                $end = $end->modify('+1 day');
            }
            $duration = max(0, $end->getTimestamp() - $start->getTimestamp());
            $breaks = [];
            if (! $day['rest'] && $duration >= 6 * 3600) {
                $breaks['rest'] = ['earliest' => $start->modify('+2 hours')->format('H:i'),
                    'latest' => $end->modify('-1 hour')->format('H:i'), 'seconds' => 1800, 'cost_minor' => 0];
                $duration -= 1800;
            }
            $days[$date] = $day + ['origin' => $origin, 'endpoint' => $endpoint, 'destination' => $region,
                'max_visits' => $day['rest'] ? 0 : $maxVisits, 'breaks' => $breaks];
            $groupDays[$date] = [
                'start' => $origin, 'end' => $endpoint, 'capacity_seconds' => $duration,
                'max_visits' => $days[$date]['max_visits'], 'destination' => $region,
                'start_destination' => $points[$origin]['destination'], 'end_destination' => $points[$endpoint]['destination'] ?? null,
            ];
            $origin = $endpoint;
        }

        return [$days, $groupDays, null];
    }

    private function scoreInput(array $place, array $input, bool $mandatory): array
    {
        $factors = [
            'priority' => $mandatory ? 1 : 0.75,
            'quality' => $place['quality'] === null ? null : min(1.0, max(0.0, (float) $place['quality'] / 100)),
            'budget' => 1 - min(1, $place['cost_minor'] / max(1, $input['budget_minor'])),
        ];
        if (in_array($input['environment'], ['indoor', 'outdoor'], true) && in_array($place['environment'], ['indoor', 'outdoor', 'mixed'], true)) {
            $factors['environment'] = $input['environment'] === $place['environment'] ? 1 : ($place['environment'] === 'mixed' ? 0.5 : 0);
        }

        return ['interests' => $place['interests'], 'factors' => $factors];
    }

    public function rankCandidates(array $places, array $input): array
    {
        $candidates = [];
        foreach ($places as $id => $place) {
            if (! $place['issues']) {
                $candidates[$id] = $this->scoreInput($place, $input, $place['priority'] === 'must_visit');
            }
        }

        return $this->scorer->rank($candidates, $input['interests']);
    }

    private function minimumInboundFare(string $target, array $matrixEvidence): int
    {
        $prices = [];
        foreach ($matrixEvidence as $row) {
            foreach ($row[$target]['dated_fares'] ?? [] as $fare) {
                $prices[] = $fare['cost_minor'];
            }
        }

        return $prices ? min($prices) : 0;
    }

    private function improveAndValidate(array $constraints, array $schedule, DirectedTravelMatrix $matrix, array &$diagnostics): array
    {
        $orders = $schedule['orders'];
        $timeline = $schedule['timeline'];
        $exactOrder = new ScheduleOptimizer(maxRepairs: 0);
        $optimizer = new TwoOpt(maxPasses: 2, maxMoves: 12);
        foreach ($orders as $date => $order) {
            $day = $constraints['days'][$date];
            $locations = array_map(fn ($id) => $constraints['visits'][$id]['location'], array_combine($order, $order));
            $improvement = $optimizer->improve($order, $locations, $matrix, $day['origin'], $day['endpoint'],
                function ($candidate) use (&$orders, &$timeline, $date, $exactOrder, $constraints, $matrix) {
                    $result = $exactOrder->optimize($constraints, array_replace($orders, [$date => $candidate]), $matrix);
                    if ($result['status'] === 'feasible') {
                        $timeline = $result['timeline'];

                        return true;
                    }

                    return false;
                });
            $orders[$date] = $improvement['order'];
            $diagnostics['optimized_routes'][$date] = $improvement;
        }

        return [$timeline, $this->scheduler->validate($constraints, $timeline, $matrix)];
    }
}
