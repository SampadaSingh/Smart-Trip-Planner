<?php

namespace App\Services\Planning;

use App\Algorithms\ScheduleOptimizer;
use App\Data\DirectedTravelMatrix;

/**
 * Gives a day with too few catalog visits a useful shape: map suggestions, time to explore the destination and a meal.
 * These are timed blocks at a location ("breaks" to the scheduler), so the exact scheduler checks them like all else.
 */
final class FreeTimePlanner
{
    private ScheduleOptimizer $exact;

    /** @var array<string, bool> Suggestions already used, so no two days repeat one. */
    private array $used = [];

    /** @var array<string, int> Days already spent exploring each destination. */
    private array $explored = [];

    public function __construct(ScheduleOptimizer $scheduler)
    {
        $this->exact = $scheduler->withoutRepairs();
    }

    /** Whether a day has room that catalog visits did not fill. */
    public function needs(array $day, int $visits, string $pace): bool
    {
        // The last day of a stay is for the journey onwards, and a day between two overnight stops has no base.
        if ($day['rest'] || $day['destination'] === null || isset($day['via'])
            || ($day['transfer'] && empty($day['single']) && $day['origin'] === $day['destination'])) {
            return false;
        }

        return $visits < (int) (config('planner.free_time.below_visits')[$pace] ?? 1);
    }

    /** Suggestions that no earlier day has used. */
    public function unused(array $sights): array
    {
        return array_values(array_filter($sights, fn ($sight) => ! isset($this->used['sight-'.$sight['id']])));
    }

    /**
     * @param  array<string, array>  $sights  Suggestions of this destination by location ID, best first.
     * @param  int  $budget  Most this day may cost.
     * @return array{array, ?array} The day with its new blocks, and its schedule. Null when nothing could be added.
     */
    public function fill(string $date, array $day, array $order, array $visits, array $sights, DirectedTravelMatrix $matrix, array $input, int $budget): array
    {
        $region = $day['destination'];
        $label = $input['destinations'][$region]['label'];
        $best = null;
        $check = function (array $breaks) use ($date, $day, $order, $visits, $matrix, $input, $budget): ?array {
            $result = $this->exact->optimize(['timezone' => $input['timezone'], 'days' => [$date => ['breaks' => $breaks] + $day],
                'budget_minor' => PHP_INT_MAX, 'visits' => array_intersect_key($visits, array_flip($order))], [$date => $order], $matrix);

            return $result['status'] === 'feasible' && $result['total_cost_minor'] <= $budget ? $result : null;
        };
        // On a full day at the destination, open time belongs after lunch: mornings are for the places themselves.
        $afternoon = ! $day['transfer'];
        $add = function (string $id, array $block) use ($afternoon, &$day, &$best, $check): bool {
            $options = [];
            for ($index = 0; $index <= count($day['breaks']); $index++) {
                $breaks = array_slice($day['breaks'], 0, $index, true) + [$id => $block] + array_slice($day['breaks'], $index, null, true);
                if (count($breaks) <= 6 && ($result = $check($breaks)) !== null) {
                    $stats = reset($result['days']);
                    $early = $afternoon && $id === 'explore' && isset($breaks['rest'])
                        && array_search('explore', array_keys($breaks), true) < array_search('rest', array_keys($breaks), true);
                    $options[] = [(int) $early, $stats['wait_seconds'] + $stats['travel_seconds'], $index, $breaks, $result];
                }
            }
            usort($options, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
            if (! $options) {
                return false;
            }
            [, , , $day['breaks'], $best] = $options[0];

            return true;
        };
        $block = fn (string $kind, string $location, int $minutes, string $title) => ['kind' => $kind, 'location' => $location, 'label' => $title,
            'earliest' => $day['start'], 'latest' => $day['end'], 'seconds' => 60 * $minutes, 'cost_minor' => 0];

        if (! $day['breaks'] && ($meal = TripSkeleton::mealWindow($day)) !== null) {
            $add('rest', $meal);
        }
        $again = ($this->explored[$region] ?? 0) > 0;
        foreach (config('planner.free_time.explore_minutes') as $minutes) {
            if ($add('explore', $block('explore', $region, $minutes, $again ? "Free time in {$label}" : "Explore {$label}"))) {
                $this->explored[$region] = ($this->explored[$region] ?? 0) + 1;
                break;
            }
        }
        $limit = (int) (config('planner.free_time.sights')[$input['pace']] ?? 2) - count($order);
        // An arrival day by shared transport ends in the centre; it has no room for a tour.
        foreach ($day['max_visits'] > 0 ? $sights : [] as $id => $sight) {
            if ($limit <= 0) {
                break;
            }
            if (! isset($this->used[$id]) && $add($id, $block('sight', $id, (int) config('planner.free_time.sight_minutes'), $sight['label']))) {
                $this->used[$id] = true;
                $limit--;
            }
        }
        while (isset($day['breaks']['explore']) && $day['breaks']['explore']['seconds'] < 60 * config('planner.free_time.explore_max_minutes')) {
            $breaks = $day['breaks'];
            $breaks['explore']['seconds'] += 1800;
            if (($result = $check($breaks)) === null) {
                break;
            }
            [$day['breaks'], $best] = [$breaks, $result];
        }

        return [$day, $best];
    }
}
