<?php

namespace App\Services\Planning;

use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;

final class ItineraryRoadFares
{
    public function __construct(private PlanningSnapshotFactory $factory) {}

    public function matrix(array $input, array $points, array $days): array
    {
        $road = $this->factory->roadMatrix($points, $input['mode']['profile']);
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
                if ($leg === null) {
                    $legs[$from][$to] = null;

                    continue;
                }
                if ($leg['meters'] > 100_000_000 || $leg['seconds'] > 10_000_000) {
                    throw new GeographicException('The road matrix returned a leg outside the supported distance or time range.');
                }
                $scope = $origin['destination'] === $target['destination'] ? $origin['destination'] : null;
                $leg['dated_fares'] = [];
                foreach ($days as $date => $day) {
                    $matches = $byDay[$date][$scope ?? 'global'] ?? $byDay[$date]['global'] ?? [];
                    if (count($matches) === 1) {
                        $rate = $matches[0];
                        $fare = $this->fare($rate, $leg['meters'], $input);
                        if ($fare !== null) {
                            $leg['dated_fares'][$date] = ['cost_minor' => $fare, 'rate_id' => $rate['id']];
                        }
                    }
                }
                $legs[$from][$to] = $leg;
            }
        }

        return [new DirectedTravelMatrix($legs, $road->source), $legs];
    }

    private function fare(array $rate, float $meters, array $input): ?int
    {
        if ($rate['currency'] !== $input['currency'] || blank($rate['source'])
            || ! in_array($rate['basis'], ['per_person', 'per_vehicle'], true)
            || ($rate['basis'] === 'per_vehicle' && $input['travelers'] > 4)) {
            return null;
        }
        $base = $this->factory->partyCost($rate['base'], $rate['currency'], $input['currency'], 1);
        $perKm = $this->factory->partyCost($rate['per_km'], $rate['currency'], $input['currency'], 1);
        $minimum = $this->factory->partyCost($rate['minimum'], $rate['currency'], $input['currency'], 1);
        $byDistance = $perKm === null ? null : (int) ceil($perKm * $meters / 1000);
        $amount = match ($rate['method']) {
            'fixed' => $base,
            'per_person' => $rate['basis'] === 'per_person' ? $base : null,
            'per_km' => $byDistance,
            'base_plus_per_km' => $base === null || $byDistance === null ? null : $base + $byDistance,
            default => null,
        };

        return $amount === null ? null : max($amount, $minimum ?? 0) * ($rate['basis'] === 'per_person' ? $input['travelers'] : 1);
    }
}
