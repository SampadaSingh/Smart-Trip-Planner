<?php

namespace App\Services\Planning;

use App\Algorithms\Haversine;
use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;

final class ItineraryRoadFares
{
    public function __construct(private PlanningSnapshotFactory $factory, private TransportCostEstimator $costs, private OfficialBusFareMatcher $official) {}

    public function matrix(array $input, array $points, array $days): array
    {
        $road = ($input['mode']['profile'] ?? null) !== null
            ? $this->factory->roadMatrix($points, $input['mode']['profile'])
            : $this->factory->estimatedMatrix($points, $input['mode']);
        $rates = array_column($input['rates'], null, 'id');
        $byDay = [];
        foreach ($days as $date => $day) {
            foreach ($rates as $rate) {
                if (($rate['from'] === null || $rate['from'] <= $date) && ($rate['to'] === null || $rate['to'] >= $date)) {
                    $byDay[$date][$rate['destination'] ?? 'global'][] = $rate;
                }
            }
        }
        $legs = [];
        foreach ($points as $from => $origin) {
            foreach ($points as $to => $target) {
                if ($from === $to) {
                    continue;
                }
                $leg = $road->leg($from, $to);
                if (($input['mode']['profile'] ?? null) === 'driving' && $this->anchor($from, $origin) && $this->anchor($to, $target)
                    && ($leg === null || $this->implausible($leg, $origin, $target))) {
                    // The journey itself is never dropped for missing road data. It is estimated and marked as such.
                    $leg = $this->factory->estimatedMatrix([$from => $origin, $to => $target],
                        array_replace($input['mode'], config('planner.fallback_route')))->leg($from, $to);
                    $leg = $leg === null ? null : $leg + ['estimated' => true];
                }
                if ($leg === null) {
                    // Known unreachable. A leg without any evidence stays missing, which means unknown.
                    if ($road->status($from, $to) === 'unreachable') {
                        $legs[$from][$to] = null;
                    }

                    continue;
                }
                if ($leg['meters'] > 100_000_000 || $leg['seconds'] > 10_000_000) {
                    throw new GeographicException('The road matrix returned a leg outside the supported distance or time range.');
                }
                $scope = $origin['destination'] === $target['destination'] ? $origin['destination'] : null;
                if (($input['mode']['code'] ?? null) === 'public-bus' && $scope === null) {
                    $candidate = $origin['destination'] ?? $target['destination'];
                    $unassigned = $origin['destination'] === null ? $origin : $target;
                    $center = $input['destinations'][$candidate] ?? null;
                    if ($candidate !== null && ($origin['destination'] === null || $target['destination'] === null)
                        && isset($center['latitude'], $center['longitude'], $unassigned['latitude'], $unassigned['longitude'])
                        && Haversine::kilometers((float) $unassigned['latitude'], (float) $unassigned['longitude'],
                            (float) $center['latitude'], (float) $center['longitude']) <= (float) config('travel.local_bus_estimate_radius_km')) {
                        $scope = $candidate;
                    }
                }
                $intercityBaseLeg = $scope === null && $this->anchor($from, $origin) && $this->anchor($to, $target);
                $leg['dated_fares'] = [];
                foreach ($days as $date => $day) {
                    if (($input['mode']['code'] ?? null) === 'public-bus' && $intercityBaseLeg
                        && ($road->source['distance_type'] ?? null) === 'road') {
                        $originName = $input['destinations'][$origin['destination'] ?? '']['label'] ?? null;
                        $targetName = $input['destinations'][$target['destination'] ?? '']['label'] ?? null;
                        $official = $originName && $targetName ? $this->official->match(
                            $input['official_bus_fares'] ?? [], $originName, $targetName, $date, $input['bus_category'] ?? 'normal'
                        ) : null;
                        if ($official !== null && abs($leg['meters'] / 1000 - (float) $official['distance_km']) / (float) $official['distance_km'] <= 0.20) {
                            $officialEstimate = $this->costs->estimate([
                                'currency' => 'NPR', 'source' => $official['source_notice_url'] ?? $official['source_url'], 'basis' => 'per_person',
                                'method' => 'fixed', 'base' => $official['selected_amount'], 'per_km' => null,
                                'minimum' => null, 'cost_kind' => 'passenger_fare', 'is_estimate' => false,
                            ], $leg['meters'], $input['travelers'], $input['currency']);
                            if ($officialEstimate !== null) {
                                $leg['dated_fares'][$date] = $officialEstimate + [
                                    'rate_id' => null, 'official_route_fare_id' => $official['id'],
                                    'fare_category' => $official['selected_category'],
                                    'source_url' => $official['source_notice_url'] ?? $official['source_url'],
                                ];

                                continue;
                            }
                        }
                    }
                    $bus = ($input['mode']['code'] ?? null) === 'public-bus';
                    $matches = $bus
                        ? ($scope !== null ? ($byDay[$date][$scope] ?? []) : ($intercityBaseLeg ? ($byDay[$date]['global'] ?? []) : []))
                        : ($byDay[$date][$scope ?? 'global'] ?? $byDay[$date]['global'] ?? []);
                    if (count($matches) === 1) {
                        $rate = $matches[0];
                        $estimate = $this->costs->estimate($rate, $leg['meters'], $input['travelers'], $input['currency']);
                        if ($estimate !== null) {
                            $leg['dated_fares'][$date] = $estimate + ['rate_id' => $rate['id']];
                        }
                    }
                }
                $legs[$from][$to] = $leg;
            }
        }

        return [new DirectedTravelMatrix($legs, $road->source), $legs];
    }

    /** Where the map lacks a mountain road, the router goes around by the next country instead of saying so. */
    private function implausible(array $leg, array $origin, array $target): bool
    {
        $km = Haversine::kilometers((float) $origin['latitude'], (float) $origin['longitude'], (float) $target['latitude'], (float) $target['longitude']);

        return $km >= (float) config('planner.journey.min_km') && $km * (float) config('planner.journey.max_route_detour') < $leg['meters'] / 1000;
    }

    /** The start, the finish or the centre of a destination: a point the journey itself connects. */
    private function anchor(string $id, array $point): bool
    {
        return $id === 'start' || $id === 'finish' || $id === $point['destination'];
    }
}
