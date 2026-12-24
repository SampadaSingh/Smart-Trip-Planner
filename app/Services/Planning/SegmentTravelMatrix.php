<?php

namespace App\Services\Planning;

use App\Data\DirectedTravelMatrix;
use App\Services\Geographic\GeographicException;
use Illuminate\Support\Sleep;

/**
 * Travel evidence for parts of a trip. Each part asks the routing provider only for its own places, so a long trip
 * never needs one oversized matrix. Legs without a usable fare stay available and are marked "unpriced".
 */
final class SegmentTravelMatrix
{
    public function __construct(private ItineraryRoadFares $fares, private JourneyLegs $journeys) {}

    /** @return array{array, array} Leg evidence by origin and target, and the provider details. */
    public function legs(array $input, array $points, array $days): array
    {
        // En-route overnight stops are positions on a leg, not places a provider should route to.
        $points = array_filter($points, fn ($point) => empty($point['via']));
        if (count($points) < 2) {
            return [[], []];
        }
        $estimated = false;
        for ($attempt = 1; ; $attempt++) {
            try {
                [$matrix, $evidence] = $this->fares->matrix($input, $points, $days);

                if ($estimated) {
                    $evidence = array_map(fn ($row) => array_map(fn ($leg) => $leg === null ? null : $leg + ['estimated' => true], $row), $evidence);
                }

                return [$this->splitLegs($this->journeys->detail($evidence, $input, $points), $days), $matrix->source];
            } catch (GeographicException $exception) {
                // Several segments mean several requests. Wait out the provider's short pacing interval;
                // anything longer goes back to the queue, where finished matrices are still cached.
                if ($exception->status !== 429 || $attempt >= 5 || ($exception->retryAfter ?? 60) > 3) {
                    // 422 means the provider has no roads for these points, so asking again cannot help. Other
                    // failures are retried through the queue first; the last attempt accepts estimates. The fallback
                    // speed is a driving speed, so other modes never use it.
                    if (($exception->status !== 422 && empty($input['allow_estimates'])) || ($input['mode']['profile'] ?? null) !== 'driving') {
                        throw $exception;
                    }
                    $input['mode'] = array_replace($input['mode'], ['profile' => null], config('planner.fallback_route'));
                    $estimated = true;

                    continue;
                }
                Sleep::for(max(1, $exception->retryAfter))->seconds();
            }
        }
    }

    /**
     * Evidence for days whose visits are already fixed (manual edits), in runs that fit the provider limit.
     *
     * @param  array<string, list<string>>  $orders
     */
    public function forOrders(array $input, array $points, array $days, array $orders): array
    {
        $max = (int) config('geographic.max_matrix_points');
        $runs = $current = [];
        $needed = [];
        foreach ($days as $date => $day) {
            $own = array_filter([$day['origin'], $day['endpoint'], $day['via']['from'] ?? null, $day['via']['to'] ?? null,
                ...array_column($day['breaks'] ?? [], 'location'), ...($orders[$date] ?? [])]);
            $joined = array_unique([...$needed, ...$own]);
            if ($current && count($joined) > $max) {
                $runs[] = [$current, $needed];
                [$current, $joined] = [[], array_unique($own)];
            }
            $current[$date] = $day;
            $needed = $joined;
        }
        $runs[] = [$current, $needed];
        $evidence = $source = [];
        foreach ($runs as [$runDays, $ids]) {
            [$legs, $from] = $this->legs($input, array_intersect_key($points, array_flip($ids)), $runDays);
            $evidence = $this->merge($evidence, $legs);
            $source = $this->source($source, $from);
        }

        return [$this->matrix($evidence, $source), $evidence];
    }

    /**
     * The provider behind a plan made of several requests. Legs of a request that fell back to estimates are marked one
     * by one, so the plan keeps the road provider of the others.
     */
    public function source(array $current, array $next): array
    {
        return $current === [] || (($current['distance_type'] ?? null) === 'estimated' && $next !== []) ? $next : $current;
    }

    public function matrix(array $evidence, array $source): DirectedTravelMatrix
    {
        return new DirectedTravelMatrix($evidence, $source, allowUnpriced: true);
    }

    /** Later evidence fills missing legs and adds the fares of its own dates. */
    public function merge(array $left, array $right): array
    {
        foreach ($right as $from => $row) {
            foreach ($row as $to => $leg) {
                if ($leg !== null && isset($left[$from][$to])) {
                    $left[$from][$to]['dated_fares'] = ($left[$from][$to]['dated_fares'] ?? []) + ($leg['dated_fares'] ?? []);
                } else {
                    $left[$from][$to] ??= $leg;
                }
            }
        }

        return $left;
    }

    /** Only the legs a finished timeline uses, so a saved long trip stays small. */
    public function used(array $evidence, array $timeline): array
    {
        $used = [];
        foreach ($timeline as $date => $events) {
            foreach ($events as $event) {
                if ($event['type'] === 'travel' && isset($evidence[$event['from']][$event['to']])) {
                    $leg = $evidence[$event['from']][$event['to']];
                    $leg['dated_fares'] = array_intersect_key($leg['dated_fares'] ?? [], [$date => true]);
                    $used = $this->merge($used, [$event['from'] => [$event['to'] => $leg]]);
                }
            }
        }

        return $used;
    }

    /** A journey longer than a day becomes equal parts. The first part carries the whole fare. */
    public function splitLegs(array $evidence, array $days): array
    {
        foreach ($days as $date => $day) {
            if (! isset($day['via'])) {
                continue;
            }
            ['from' => $from, 'to' => $to, 'part' => $part, 'parts' => $parts, 'fare_date' => $fareDate] = $day['via'];
            $whole = $evidence[$from][$to] ?? null;
            if ($whole === null) {
                continue;
            }
            $fare = $whole['dated_fares'][$fareDate] ?? $whole['dated_fares'][$date] ?? null;
            if ($fare !== null && $part > 1) {
                $fare = ['cost_minor' => 0, 'included' => true] + $fare;
            }
            $evidence[$day['origin']][$day['endpoint']] = array_replace($this->journeys->dayPart($whole, $part, $parts),
                ['dated_fares' => $fare === null ? [] : [$date => $fare]]);
        }

        return $evidence;
    }
}
