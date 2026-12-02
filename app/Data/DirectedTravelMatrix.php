<?php

declare(strict_types=1);

namespace App\Data;

use InvalidArgumentException;

final class DirectedTravelMatrix
{
    /**
     * @param  array<string, array<string, ?array{seconds: int|float, meters: int|float, cost_minor?: ?int, walking_meters?: ?int}>>  $legs
     *                                                                                                                                       A null cell is known unreachable. A missing cell has unknown support. Leg prices are for the whole party.
     */
    public function __construct(private readonly array $legs, public readonly array $source = [])
    {
        foreach ($legs as $from => $row) {
            foreach ($row as $to => $leg) {
                if ($leg === null) {
                    continue;
                }
                foreach (['seconds', 'meters'] as $metric) {
                    $value = $leg[$metric] ?? null;
                    if (! (is_float($value) || is_int($value)) || ! is_finite($value) || $value < 0 || $value > 1e12) {
                        throw new InvalidArgumentException("Invalid {$metric} for leg {$from} to {$to}.");
                    }
                }
                foreach (['cost_minor', 'walking_meters'] as $metric) {
                    $value = $leg[$metric] ?? null;
                    if ($value !== null && (! is_int($value) || $value < 0)) {
                        throw new InvalidArgumentException("Invalid {$metric} for leg {$from} to {$to}.");
                    }
                }
            }
        }
    }

    public function leg(string $from, string $to, ?string $date = null): ?array
    {
        if ($from === $to) {
            return ['seconds' => 0, 'meters' => 0, 'cost_minor' => 0, 'walking_meters' => 0];
        }
        $leg = $this->legs[$from][$to] ?? null;
        if ($leg !== null && $date !== null && isset($leg['dated_fares'])) {
            $leg['cost_minor'] = $leg['dated_fares'][$date]['cost_minor'] ?? null;
            $leg['rate_id'] = $leg['dated_fares'][$date]['rate_id'] ?? null;
        }

        return $leg;
    }

    public function status(string $from, string $to): string
    {
        if ($from === $to) {
            return 'supported';
        }
        if (! array_key_exists($to, $this->legs[$from] ?? [])) {
            return 'unknown';
        }

        return $this->legs[$from][$to] === null ? 'unreachable' : 'supported';
    }
}
