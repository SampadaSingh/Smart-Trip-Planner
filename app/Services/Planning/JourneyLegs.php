<?php

namespace App\Services\Planning;

use App\Algorithms\Haversine;

/**
 * Turns a long leg into the journey a traveller makes: the ride, meal stops, the change at a hub and the local ride.
 * The leg keeps one total time, so scheduling and validation treat it as a single journey. Times are estimates.
 */
final class JourneyLegs
{
    /** @param  array<string, array<string, ?array>>  $evidence */
    public function detail(array $evidence, array $input, array $points): array
    {
        $rules = config('planner.journey');
        foreach ($evidence as $from => $row) {
            foreach ($row as $to => $leg) {
                $a = $points[$from] ?? null;
                $b = $points[$to] ?? null;
                if ($leg === null || $a === null || $b === null || isset($leg['stops']) || $leg['meters'] < 1000 * $rules['min_km']
                    || ($a['destination'] !== null && $a['destination'] === $b['destination'])) {
                    continue;
                }
                if (($input['mode']['profile'] ?? null) === 'driving') {
                    $leg['seconds'] = max($leg['seconds'], (int) ceil($leg['meters'] * 3.6 / $rules['max_average_kph']));
                }
                $evidence[$from][$to] = $this->journey($leg, $a, $b, $input, $rules);
            }
        }

        return $evidence;
    }

    private function journey(array $leg, array $a, array $b, array $input, array $rules): array
    {
        $shared = in_array($input['mode']['code'] ?? null, $rules['shared_modes'], true);
        $leaving = $shared ? $this->hub($input, $a, $b, $rules) : null;
        $arriving = $shared ? $this->hub($input, $b, $a, $rules) : null;
        if ($leaving !== null && $arriving !== null && $leaving['label'] === $arriving['label']) {
            return $leg;
        }
        $rideFrom = $leaving ?? $a;
        $rideTo = $arriving ?? $b;
        $seconds = (int) ceil($leg['seconds']);
        $meters = (int) ceil($leg['meters']);
        if ($leaving !== null || $arriving !== null) {
            // The same estimate as the whole leg, over the part between the hubs.
            $share = $this->km($rideFrom, $rideTo) / max(0.001, $this->km($a, $b));
            $seconds = (int) ceil($seconds * $share);
            $meters = (int) ceil($meters * $share);
        }
        $stops = [];
        if ($leaving !== null) {
            array_push($stops, $this->local($a, $leaving, $rules), $this->change($leaving, $rules));
        }
        array_push($stops, ...$this->ride($seconds, $meters, $rules));
        if ($arriving !== null) {
            array_push($stops, $this->change($arriving, $rules), $this->local($arriving, $b, $rules));
        }
        if (count($stops) === 1) {
            return $leg;
        }

        return array_replace($leg, ['seconds' => array_sum(array_column($stops, 'seconds')),
            'meters' => array_sum(array_column($stops, 'meters')), 'stops' => $stops]);
    }

    /**
     * One day of a journey that takes several. The change to a local ride stays at the end it belongs to, and the day
     * gets its own meal stops.
     */
    public function dayPart(array $leg, int $part, int $parts): array
    {
        $rules = config('planner.journey');
        $seconds = $this->part((int) ceil($leg['seconds']), $part, $parts);
        $meters = $this->part((int) ceil($leg['meters']), $part, $parts);
        $stops = $leg['stops'] ?? [];
        $main = array_keys(array_filter($stops, fn ($stop) => $stop['kind'] === 'ride'));
        $before = $part === 1 && $main ? array_slice($stops, 0, $main[0]) : [];
        $after = $part === $parts && $main ? array_slice($stops, end($main) + 1) : [];
        $around = [...$before, ...$after];
        $ride = $seconds - array_sum(array_column($around, 'seconds'));
        $road = $meters - array_sum(array_column($around, 'meters'));
        if ($ride <= 0 || $road <= 0) {
            [$before, $after, $ride, $road] = [[], [], $seconds, $meters];
        }
        $pauses = $this->pauses($ride, $rules);
        $stops = [...$before, ...$this->ride($ride - 60 * $pauses * $rules['pause_minutes'], $road, $rules, $pauses), ...$after];
        unset($leg['stops']);

        return array_replace($leg, ['seconds' => $seconds, 'meters' => $meters]) + (count($stops) > 1 ? ['stops' => $stops] : []);
    }

    private function pauses(int $seconds, array $rules): int
    {
        return max(0, (int) ceil($seconds / (60 * $rules['pause_every_minutes'])) - 1);
    }

    /** A ride broken by meal stops. */
    private function ride(int $seconds, int $meters, array $rules, ?int $pauses = null): array
    {
        $pauses ??= $this->pauses($seconds, $rules);
        $stops = [];
        for ($part = 1; $part <= $pauses + 1; $part++) {
            $stops[] = ['kind' => 'ride', 'seconds' => $this->part($seconds, $part, $pauses + 1), 'meters' => $this->part($meters, $part, $pauses + 1)];
            if ($part <= $pauses) {
                $stops[] = ['kind' => 'pause', 'seconds' => 60 * $rules['pause_minutes']];
            }
        }

        return $stops;
    }

    /** The hub of $place when it lies on the way from $other rather than behind it. */
    private function hub(array $input, array $place, array $other, array $rules): ?array
    {
        $hub = $input['hubs'][$place['destination'] ?? ''] ?? null;
        if ($hub === null) {
            return null;
        }
        $rest = $this->km($other, $hub);
        $local = $this->km($hub, $place);

        return $rest > $local && ($rest + $local) <= $rules['hub_max_detour'] * $this->km($other, $place) ? $hub : null;
    }

    private function local(array $from, array $to, array $rules): array
    {
        $meters = (int) ceil(1000 * $this->km($from, $to) * $rules['local_distance_factor']);

        return ['kind' => 'local', 'meters' => $meters,
            'seconds' => max(60 * $rules['local_min_minutes'], (int) ceil($meters * 3.6 / $rules['local_speed_kph']))];
    }

    private function change(array $hub, array $rules): array
    {
        return ['kind' => 'transfer', 'seconds' => 60 * $rules['transfer_minutes']] + $hub;
    }

    private function part(int $total, int $number, int $parts): int
    {
        return intdiv($total * $number, $parts) - intdiv($total * ($number - 1), $parts);
    }

    private function km(array $a, array $b): float
    {
        return Haversine::kilometers((float) $a['latitude'], (float) $a['longitude'], (float) $b['latitude'], (float) $b['longitude']);
    }
}
