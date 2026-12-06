<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Algorithms\Haversine;
use App\Data\DirectedTravelMatrix;
use App\Models\Attraction;
use App\Services\Geographic\DistanceMatrixService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class PlanningSnapshotFactory
{
    public function __construct(private readonly DistanceMatrixService $matrix, private readonly OpeningHoursService $hours) {}

    /**
     * @param  array<string, array{latitude: float|string, longitude: float|string}>  $points
     * @param  array<string, array<string, array{cost_minor?: ?int, walking_meters?: ?int}>>  $legEvidence
     */
    public function roadMatrix(array $points, string $profile, array $legEvidence = []): DirectedTravelMatrix
    {
        ksort($points, SORT_STRING);
        if (array_key_exists('', $points)) {
            throw new InvalidArgumentException('Route location IDs must be nonempty.');
        }
        if (count($points) < 2) {
            return new DirectedTravelMatrix([]);
        }
        $result = $this->matrix->matrix(array_values($points), $profile);
        $ids = array_keys($points);
        $legs = [];
        foreach ($ids as $row => $from) {
            foreach ($ids as $column => $to) {
                if ($from === $to) {
                    continue;
                }
                $seconds = $result['durations'][$row][$column];
                $legs[$from][$to] = $seconds === null ? null : [
                    'seconds' => $seconds,
                    'meters' => $result['distances'][$row][$column],
                    'cost_minor' => $legEvidence[$from][$to]['cost_minor'] ?? null,
                    'walking_meters' => $legEvidence[$from][$to]['walking_meters'] ?? null,
                ];
            }
        }

        return new DirectedTravelMatrix($legs, array_intersect_key($result, array_flip(['provider', 'profile', 'distance_type', 'retrieved_at'])));
    }

    /** Approximate distance and time only; no path, road access or service availability is asserted. */
    public function estimatedMatrix(array $points, array $mode): DirectedTravelMatrix
    {
        $speed = (float) ($mode['estimated_speed_kph'] ?? 0);
        $factor = (float) ($mode['distance_factor'] ?? 0);
        if ($speed < 1 || $speed > 120 || $factor < 1 || $factor > 3
            || count($points) > (int) config('geographic.max_matrix_points', 20)) {
            throw new InvalidArgumentException('Transport distance estimate configuration is invalid.');
        }
        $legs = [];
        foreach ($points as $from => $origin) {
            foreach ($points as $to => $target) {
                if ($from === $to) {
                    continue;
                }
                if (! isset($origin['latitude'], $origin['longitude'], $target['latitude'], $target['longitude'])) {
                    $legs[$from][$to] = null;

                    continue;
                }
                try {
                    $straight = Haversine::meters((float) $origin['latitude'], (float) $origin['longitude'],
                        (float) $target['latitude'], (float) $target['longitude']);
                } catch (InvalidArgumentException) {
                    $legs[$from][$to] = null;

                    continue;
                }
                $meters = (int) ceil($straight * $factor);
                $legs[$from][$to] = $meters > 1_000_000 ? null : [
                    'seconds' => (int) ceil($meters * 3.6 / $speed), 'meters' => $meters, 'cost_minor' => null,
                ];
            }
        }

        return new DirectedTravelMatrix($legs, ['provider' => 'distance_estimate',
            'profile' => $mode['code'], 'distance_type' => 'estimated', 'retrieved_at' => now()->toIso8601String(),
            'assumption' => "Straight-line distance multiplied by {$factor}; {$speed} km/h average. No route geometry or service availability."]);
    }

    /**
     * Expand reviewed hours over the absolute range, including outside the trip's local dates if needed.
     * Unknown civil dates stay null; an empty list means a reviewed closure.
     */
    public function openingHours(Attraction $attraction, DateTimeImmutable $from, DateTimeImmutable $until): ?array
    {
        if ($until <= $from || (float) $until->getTimestamp() - $from->getTimestamp() > 92 * 86400) {
            throw new InvalidArgumentException('Provide a positive hours snapshot range of at most 92 elapsed days.');
        }
        if (! in_array($attraction->hours_timezone, DateTimeZone::listIdentifiers(), true)) {
            return null;
        }
        $zone = new DateTimeZone($attraction->hours_timezone);
        $start = $from->setTimezone($zone)->format('Y-m-d');
        $end = (new DateTimeImmutable('@'.($until->getTimestamp() - 1)))->setTimezone($zone)->format('Y-m-d');
        // Calendar dates are enumerated independently of local DST transitions.
        $date = new DateTimeImmutable($start, new DateTimeZone('UTC'));
        $dates = [];
        while ($date->format('Y-m-d') <= $end) {
            $dates[] = $date->format('Y-m-d');
            $date = $date->modify('+1 day');
        }
        $windows = [];
        foreach ($this->hours->forDates($attraction, $dates) as $civilDate => $result) {
            $windows[$civilDate] = $result['status'] === 'unknown' ? null : [];
            foreach ($result['windows'] as $window) {
                $opens = (new DateTimeImmutable($window['opens_at']))->getTimestamp();
                $closes = (new DateTimeImmutable($window['closes_at']))->getTimestamp();
                if ($closes <= $opens) {
                    // A DST jump can collapse a reviewed wall-clock interval.
                    continue;
                }
                $windows[$civilDate][] = [$opens, $closes];
            }
        }

        return ['timezone' => $attraction->hours_timezone, 'dates' => $windows];
    }

    /**
     * Convert two-decimal storage to party minor units. The caller expands the reviewed basis
     * into billable units (e.g., headcount, vehicles or rooms/nights) and prepares reserve lines.
     */
    public function partyCost(mixed $decimal, ?string $currency, string $budgetCurrency, int $billableUnits): ?int
    {
        if ($billableUnits < 1) {
            throw new InvalidArgumentException('Billable quantity must be positive.');
        }
        if ($decimal === null || $currency === null || $currency !== $budgetCurrency) {
            return null;
        }
        if (! is_string($decimal) || ! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/D', $decimal, $parts)) {
            throw new InvalidArgumentException('Money must be a nonnegative decimal storage string with at most two fractional digits.');
        }
        $minor = ltrim($parts[1].str_pad($parts[2] ?? '', 2, '0'), '0');
        $max = (string) intdiv(PHP_INT_MAX, $billableUnits);
        if (strlen($minor) > strlen($max) || (strlen($minor) === strlen($max) && strcmp($minor, $max) > 0)) {
            throw new InvalidArgumentException('Party cost exceeds the supported integer range.');
        }

        return (int) $minor * $billableUnits;
    }
}
