<?php

namespace App\Services\Planning;

final class TransportCostEstimator
{
    public function __construct(private PlanningSnapshotFactory $factory) {}

    public function estimate(array $rate, float $meters, int $travelers, string $currency): ?array
    {
        if ($meters < 0 || ! is_finite($meters) || $travelers < 1 || $rate['currency'] !== $currency
            || blank($rate['source']) || ! in_array($rate['basis'], ['per_person', 'per_vehicle'], true)) {
            return null;
        }
        $capacity = $rate['capacity'] ?? 4; // Legacy vehicle rates assumed one vehicle for up to four.
        if ($rate['basis'] === 'per_vehicle' && $capacity !== null && $travelers > $capacity) {
            return null;
        }

        $base = $this->factory->partyCost($rate['base'], $currency, $currency, 1);
        $minimum = $this->factory->partyCost($rate['minimum'], $currency, $currency, 1);
        if (($rate['fuel_price'] ?? null) !== null || ($rate['fuel_consumption'] ?? null) !== null) {
            if ($rate['method'] !== 'per_km' || $rate['basis'] !== 'per_vehicle'
                || ($rate['fuel_price'] ?? null) === null || ($rate['fuel_consumption'] ?? null) === null
                || (float) $rate['fuel_consumption'] <= 0) {
                return null;
            }
            $fuelMinor = $this->factory->partyCost($rate['fuel_price'], $currency, $currency, 1);
            $byDistance = $fuelMinor === null ? null : (int) ceil($fuelMinor * (float) $rate['fuel_consumption'] * $meters / 100_000);
        } else {
            $perKm = $this->factory->partyCost($rate['per_km'], $currency, $currency, 1);
            $byDistance = $perKm === null ? null : (int) ceil($perKm * $meters / 1000);
        }
        $unit = match ($rate['method']) {
            'fixed' => $base,
            'per_person' => $rate['basis'] === 'per_person' ? $base : null,
            'per_km' => $byDistance,
            'base_plus_per_km' => $base === null || $byDistance === null ? null : $base + $byDistance,
            default => null,
        };
        if ($unit === null) {
            return null;
        }
        $unit = max($unit, $minimum ?? 0);
        $total = $unit * ($rate['basis'] === 'per_person' ? $travelers : 1);

        return ['cost_minor' => $total, 'unit_minor' => $unit, 'basis' => $rate['basis'],
            'cost_kind' => $rate['cost_kind'] ?? 'passenger_fare', 'is_estimate' => (bool) ($rate['is_estimate'] ?? false)];
    }
}
