<?php

declare(strict_types=1);

namespace App\Algorithms;

use App\Data\DirectedTravelMatrix;
use InvalidArgumentException;

final class GeographicClusterer
{
    public function __construct(
        private readonly int $maxPlaces = 60,
        private readonly int $maxDays = 14,
        private readonly int $maxVisitsPerDay = 12,
    ) {
        if (min($maxPlaces, $maxDays, $maxVisitsPerDay) < 1) {
            throw new InvalidArgumentException('Clustering limits must be positive.');
        }
    }

    /**
     * Groups are route candidates. Proximity is great-circle meters, while capacity uses directed road seconds.
     *
     * @param  array<string, array{location: string, destination: string, latitude: ?float, longitude: ?float, visit_seconds: ?int, mandatory?: bool, day?: string}>  $places
     * @param  array<string, array{start: string, end: ?string, capacity_seconds: int, max_visits: int, destination?: string, start_destination?: string, end_destination?: string}>  $days
     * @param  array<string, int>  $requiredDestinations  Minimum distinct days of coverage per destination.
     */
    public function group(array $places, array $days, DirectedTravelMatrix $matrix, array $requiredDestinations = []): array
    {
        if (count($places) > $this->maxPlaces || count($days) > $this->maxDays || count($requiredDestinations) > $this->maxPlaces + $this->maxDays) {
            return ['status' => 'resource_limit', 'groups' => [], 'unassigned' => [], 'reasons' => [['code' => 'input_limit']], 'insertions_checked' => 0];
        }
        ksort($places, SORT_STRING);
        ksort($days, SORT_STRING);
        ksort($requiredDestinations, SORT_STRING);
        foreach ($requiredDestinations as $minimum) {
            if (! is_int($minimum) || $minimum < 1) {
                throw new InvalidArgumentException('Required destination days must be positive integers.');
            }
        }
        $groups = array_fill_keys(array_keys($days), ['order' => [], 'visit_seconds' => 0, 'travel_seconds' => null]);
        $unassigned = [];
        foreach ($days as $day) {
            if ($day['start'] === '' || $day['end'] === '' || ! is_int($day['max_visits']) || $day['max_visits'] < 0
                || $day['max_visits'] > $this->maxVisitsPerDay || ! is_int($day['capacity_seconds']) || $day['capacity_seconds'] < 0) {
                throw new InvalidArgumentException('Invalid day capacity or endpoint.');
            }
        }
        foreach ($places as $id => $place) {
            if ((string) $id === '' || $place['location'] === '' || $place['destination'] === '') {
                throw new InvalidArgumentException('Visit, location and destination IDs must be nonempty.');
            }
            if (! isset($place['latitude'], $place['longitude'], $place['visit_seconds'])) {
                $unassigned[$id] = 'missing_place_data';
            } else {
                Haversine::validate($place['latitude'], $place['longitude']);
                if (! is_int($place['visit_seconds']) || $place['visit_seconds'] <= 0) {
                    throw new InvalidArgumentException('Visit duration must be a positive number of seconds.');
                }
            }
        }

        $checks = 0;
        $remaining = array_diff_key($places, $unassigned);
        // Place fixed-day and mandatory visits first. The coverage preference spreads required destinations across days.
        foreach ([true, false] as $fixedDay) {
            foreach ($remaining as $id => $place) {
                if (isset($place['day']) !== $fixedDay || (! $fixedDay && ! ($place['mandatory'] ?? false))) {
                    continue;
                }
                $this->assign((string) $id, $places, $days, $groups, $matrix, $requiredDestinations, $checks);
            }
            $remaining = array_diff_key($remaining, $this->assigned($groups));
        }
        // Seed missing coverage ahead of the remaining optional suggestions.
        foreach ($requiredDestinations as $destination => $minimum) {
            foreach ($remaining as $id => $place) {
                if ($this->coverage((string) $destination, $places, $days, $groups, $matrix) >= $minimum) {
                    break;
                }
                if ($place['destination'] === (string) $destination
                    && $this->assign((string) $id, $places, $days, $groups, $matrix, $requiredDestinations, $checks, true) === null) {
                    unset($remaining[$id]);
                }
            }
        }
        foreach ($groups as $dayId => $group) {
            if ($group['order'] || ! $remaining) {
                continue;
            }
            $assigned = array_intersect_key($places, $this->assigned($groups));
            $ids = array_keys($remaining);
            $distances = array_map(fn ($candidate) => $this->proximity($candidate, $assigned), $remaining);
            usort($ids, fn ($a, $b) => ($distances[$b] <=> $distances[$a]) ?: strcmp((string) $a, (string) $b));
            foreach ($ids as $id) {
                if ($this->assign((string) $id, $places, $days, $groups, $matrix, $requiredDestinations, $checks, onlyDay: (string) $dayId) === null) {
                    unset($remaining[$id]);
                    break;
                }
            }
        }
        // Retry once after other assignments have made additional directed insertions possible.
        for ($pass = 0; $pass < 2 && $remaining; $pass++) {
            foreach ($remaining as $id => $place) {
                $failure = $this->assign((string) $id, $places, $days, $groups, $matrix, $requiredDestinations, $checks);
                if ($failure === null) {
                    unset($remaining[$id], $unassigned[$id]);
                } else {
                    $unassigned[$id] = $failure;
                }
            }
        }

        $reasons = [];
        foreach ($days as $id => $day) {
            [$travel, $failure] = $this->travel($groups[$id]['order'], $places, $day, $matrix);
            $groups[$id]['travel_seconds'] = $travel;
            if ($failure !== null || $travel > $day['capacity_seconds'] - $groups[$id]['visit_seconds']) {
                $reasons[] = ['code' => $failure ?? 'day_capacity', 'day' => (string) $id];
            }
        }
        ksort($unassigned, SORT_STRING);
        $unassignedVisits = [];
        foreach ($unassigned as $id => $code) {
            $item = ['code' => $code, 'visit' => (string) $id, 'mandatory' => $places[$id]['mandatory'] ?? false];
            $unassignedVisits[] = $item;
            if ($item['mandatory'] || isset($places[$id]['day'])) {
                $reasons[] = $item;
            }
        }
        foreach ($requiredDestinations as $destination => $minimum) {
            $actual = $this->coverage((string) $destination, $places, $days, $groups, $matrix);
            if ($actual < $minimum) {
                $unknownPlaces = array_filter($unassignedVisits, fn ($item) => $places[$item['visit']]['destination'] === (string) $destination
                    && in_array($item['code'], ['missing_place_data', 'unknown_leg'], true));
                $reasons[] = ['code' => $unknownPlaces ? 'unknown_destination_coverage' : 'required_destination', 'destination' => (string) $destination,
                    'required' => $minimum, 'actual' => $actual];
            }
        }
        $status = 'grouped';
        foreach ($reasons as $reason) {
            if (! in_array($reason['code'], ['missing_place_data', 'unknown_leg', 'unknown_destination_coverage'], true)) {
                $status = 'infeasible';
                break;
            }
            $status = 'incomplete_data';
        }

        return ['status' => $status, 'groups' => $groups, 'unassigned' => $unassignedVisits, 'reasons' => $reasons, 'insertions_checked' => $checks];
    }

    private function assign(string $id, array $places, array $days, array &$groups, DirectedTravelMatrix $matrix, array $required, int &$checks, bool $coverageOnly = false, ?string $onlyDay = null): ?string
    {
        $place = $places[$id];
        $needCoverage = $coverageOnly || (isset($required[$place['destination']])
            && $this->coverage($place['destination'], $places, $days, $groups, $matrix) < $required[$place['destination']]);
        $best = null;
        $failure = 'no_compatible_day';
        foreach ($days as $dayId => $day) {
            if (($onlyDay !== null && $onlyDay !== (string) $dayId)
                || (isset($place['day']) && $place['day'] !== (string) $dayId)
                || (isset($day['destination']) && $day['destination'] !== $place['destination'])) {
                continue;
            }
            $group = $groups[$dayId];
            $addsCoverage = ! $this->covers($place['destination'], $group, $day, $places, $matrix);
            if ($coverageOnly && ! $addsCoverage) {
                continue;
            }
            $capacity = $day['capacity_seconds'] - $group['visit_seconds'];
            if (count($group['order']) >= $day['max_visits'] || $place['visit_seconds'] > $capacity) {
                $failure = $failure === 'no_compatible_day' ? 'day_capacity' : $failure;

                continue;
            }
            $visitSeconds = $group['visit_seconds'] + $place['visit_seconds'];
            $proximity = $this->proximity($place, array_map(fn ($other) => $places[$other], $group['order']));
            for ($index = 0; $index <= count($group['order']); $index++) {
                $checks++;
                $order = $group['order'];
                array_splice($order, $index, 0, [$id]);
                [$travel, $legFailure] = $this->travel($order, $places, $day, $matrix);
                if ($legFailure !== null || $travel > $day['capacity_seconds'] - $visitSeconds) {
                    $failure = $this->insertionFailure($failure, $legFailure ?? 'day_capacity');

                    continue;
                }
                $rank = [$needCoverage && ! $addsCoverage ? 1 : 0, $proximity, $travel, count($group['order'])];
                if ($best === null || $rank < $best['rank']) {
                    $best = ['rank' => $rank, 'day' => $dayId, 'group' => ['order' => $order, 'visit_seconds' => $visitSeconds, 'travel_seconds' => $travel]];
                }
            }
        }
        if ($best === null) {
            return $failure;
        }
        $groups[$best['day']] = $best['group'];

        return null;
    }

    private function proximity(array $place, array $neighbors): float
    {
        $meters = INF;
        foreach ($neighbors as $neighbor) {
            $meters = min($meters, Haversine::meters($place['latitude'], $place['longitude'], $neighbor['latitude'], $neighbor['longitude']));
        }

        return $meters;
    }

    private function insertionFailure(string $existing, string $candidate): string
    {
        $priority = ['no_compatible_day' => 0, 'day_capacity' => 1, 'unreachable_leg' => 2, 'unknown_leg' => 3];

        return $priority[$candidate] > $priority[$existing] ? $candidate : $existing;
    }

    private function travel(array $order, array $places, array $day, DirectedTravelMatrix $matrix): array
    {
        $locations = array_map(fn ($id) => $places[$id]['location'], $order);
        if ($day['end'] !== null) {
            $locations[] = $day['end'];
        }
        $travel = 0;
        $from = $day['start'];
        $unknown = false;
        foreach ($locations as $to) {
            $leg = $matrix->leg($from, $to);
            if ($leg !== null) {
                $travel += (int) ceil($leg['seconds']);
            } elseif ($matrix->status($from, $to) === 'unreachable') {
                return [null, 'unreachable_leg'];
            } else {
                $unknown = true;
            }
            $from = $to;
        }

        return $unknown ? [null, 'unknown_leg'] : [$travel, null];
    }

    private function coverage(string $destination, array $places, array $days, array $groups, DirectedTravelMatrix $matrix): int
    {
        $count = 0;
        foreach ($groups as $id => $group) {
            $count += (int) $this->covers($destination, $group, $days[$id], $places, $matrix);
        }

        return $count;
    }

    private function covers(string $destination, array $group, array $day, array $places, DirectedTravelMatrix $matrix): bool
    {
        if ($destination === ($day['start_destination'] ?? null)) {
            return true;
        }
        foreach ($group['order'] as $id) {
            if ($places[$id]['destination'] === $destination) {
                return true;
            }
        }

        return $day['end'] !== null && $destination === ($day['end_destination'] ?? null)
            && ($group['order'] || $matrix->leg($day['start'], $day['end']) !== null);
    }

    private function assigned(array $groups): array
    {
        $assigned = [];
        foreach ($groups as $group) {
            foreach ($group['order'] as $id) {
                $assigned[$id] = true;
            }
        }

        return $assigned;
    }
}
