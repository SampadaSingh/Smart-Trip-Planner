<?php

namespace App\Services\Planning;

use App\Algorithms\Haversine;
use App\Algorithms\ScheduleOptimizer;
use App\Algorithms\TwoOpt;
use App\Data\DirectedTravelMatrix;

/**
 * Places the visits of one segment on its days. Days are checked one at a time by the exact scheduler, so a day that
 * is too full only loses its own lowest-ranked optional visits. Those are tried on other days before being left out.
 */
final class SegmentSchedule
{
    /** @var array<string, list<string>> */
    public array $orders;

    /** @var array<string, array> Latest accepted check of each day. */
    public array $results = [];

    /** @var array<string, array> Visit ID => why it could not be placed. */
    public array $rejected = [];

    /** @var array<string, string> Placed visit => the nearby visit it stands in for. */
    public array $replacements = [];

    public int $checks = 0;

    public int $moved = 0;

    private ScheduleOptimizer $exact;

    /** @var array<string, int> */
    private array $rank;

    private array $cache = [];

    /**
     * @param  array<string, array>  $visits  In ranked order, best first.
     * @param  int  $optionalLimit  Most this segment may cost while adding optional visits.
     * @param  int  $requiredLimit  Most it may cost when that is needed for a must-visit place.
     */
    public function __construct(ScheduleOptimizer $scheduler, private DirectedTravelMatrix $matrix, private string $timezone,
        private array $days, private array $visits, private int $optionalLimit, private int $requiredLimit, private int $maxChecks)
    {
        $this->exact = $scheduler->withoutRepairs();
        $this->rank = array_flip(array_keys($visits));
        $this->orders = array_fill_keys(array_keys($days), []);
        foreach ($days as $date => $_) {
            $this->results[$date] = $this->check($date, []);
        }
    }

    /** @param  array<string, list<string>>  $initial  Proposed visits per day. */
    public function plan(array $initial): void
    {
        foreach ($initial as $date => $order) {
            $order = array_values($order);
            while ($order && ! $this->accept($date, $order)) {
                // Drop the lowest-ranked optional visit and retry; required ones are placed separately below.
                $optional = array_filter($order, fn ($id) => ! $this->visits[$id]['mandatory']);
                if (! $optional) {
                    break;
                }
                usort($optional, fn ($a, $b) => $this->rank[$b] <=> $this->rank[$a]);
                $order = array_values(array_diff($order, [$optional[0]]));
            }
        }
        foreach ($this->visits as $id => $visit) {
            if ($visit['mandatory'] && ! $this->placed($id)) {
                $this->force($id);
            }
        }
        $this->fill($initial);
        $this->upgrade();
        $this->balance();
    }

    /** Shorten each day's route. The usual order of similar itineraries only decides between equally short ones. */
    public function improve(TwoOpt $optimizer, array $usualOrder): array
    {
        $diagnostics = [];
        foreach ($this->orders as $date => $order) {
            $locations = array_map(fn ($id) => $this->visits[$id]['location'], array_combine($order, $order));
            $diagnostics[$date] = $optimizer->improve($order, $locations, $this->matrix, $this->days[$date]['origin'], $this->days[$date]['endpoint'],
                fn ($candidate) => $this->accept($date, $candidate));
            $known = array_values(array_filter($this->orders[$date], fn ($id) => isset($usualOrder[$id])));
            if (count($known) < 2) {
                continue;
            }
            usort($known, fn ($a, $b) => $usualOrder[$a] <=> $usualOrder[$b]);
            $usual = array_map(function ($id) use (&$known, $usualOrder) {
                return isset($usualOrder[$id]) ? array_shift($known) : $id;
            }, $this->orders[$date]);
            $check = $usual === $this->orders[$date] ? null : $this->check($date, $usual);
            if ($check !== null && $check['issue'] === null && $check['travel'] <= $this->results[$date]['travel']
                && $check['cost'] <= $this->results[$date]['cost'] && $this->accept($date, $usual)) {
                $diagnostics[$date]['order'] = $usual;
            }
        }

        return $diagnostics;
    }

    public function cost(): int
    {
        return array_sum(array_column($this->results, 'cost'));
    }

    public function placed(string $id): bool
    {
        return in_array($id, array_merge(...array_values($this->orders)), true);
    }

    private function fill(array $initial): void
    {
        $initial = array_merge([], ...array_values($initial));
        $queue = array_keys(array_filter($this->visits, fn ($visit, $id) => ! $visit['mandatory'] && ! $this->placed($id), ARRAY_FILTER_USE_BOTH));
        $standIn = null;
        while ($queue) {
            $id = array_shift($queue);
            $issue = $this->insert($id);
            if ($issue === null) {
                unset($this->rejected[$id]);
                $this->moved += (int) in_array($id, $initial, true);
                if ($standIn !== null && $this->near($id, $standIn)) {
                    $this->replacements[$id] = $standIn;
                }
                $standIn = null;

                continue;
            }
            $this->rejected[$id] = $issue;
            $standIn = null;
            if ($issue['code'] === 'daily_visit_limit') {
                continue;
            }
            // Try the best remaining place nearby before the rest of the list.
            foreach ($queue as $index => $candidate) {
                if ($this->near($candidate, $id)) {
                    unset($queue[$index]);
                    array_unshift($queue, $candidate);
                    $queue = array_values($queue);
                    $standIn = $id;
                    break;
                }
            }
        }
    }

    /** Swap a placed optional visit for a better-ranked one that was left out, when the better one fits in its place. */
    private function upgrade(): void
    {
        $left = array_filter(array_keys($this->rejected), fn ($id) => ! $this->visits[$id]['mandatory']);
        usort($left, fn ($a, $b) => $this->rank[$a] <=> $this->rank[$b]);
        foreach ($left as $id) {
            $weaker = [];
            foreach ($this->orders as $date => $order) {
                foreach ($order as $other) {
                    if (! $this->visits[$other]['mandatory'] && $this->rank[$other] > $this->rank[$id]) {
                        $weaker[$other] = $date;
                    }
                }
            }
            uksort($weaker, fn ($a, $b) => $this->rank[$b] <=> $this->rank[$a]);
            foreach (array_slice($weaker, 0, 8, true) as $other => $date) {
                $before = [$this->orders[$date], $this->results[$date]];
                if ($this->accept($date, array_values(array_diff($this->orders[$date], [$other]))) && $this->insert($id, [$date]) === null) {
                    unset($this->rejected[$id]);
                    $this->rejected[$other] = ['code' => 'schedule_repair'];
                    unset($this->replacements[$other]);
                    break;
                }
                [$this->orders[$date], $this->results[$date]] = $before;
            }
        }
    }

    /** Put a visit on the day where it adds the least travel, preferring lighter days. Returns why it failed. */
    private function insert(string $id, ?array $onlyDates = null): ?array
    {
        $options = [];
        $reason = null;
        foreach ($this->orders as $date => $order) {
            if (($onlyDates !== null && ! in_array($date, $onlyDates, true)) || $this->days[$date]['max_visits'] === 0) {
                continue;
            }
            if (count($order) >= $this->days[$date]['max_visits']) {
                $reason ??= ['code' => 'daily_visit_limit'];

                continue;
            }
            $positions = [];
            for ($index = 0; $index <= count($order); $index++) {
                $added = $this->added($date, $order, $index, $id);
                if ($added === null) {
                    $reason = ['code' => 'unreachable_leg'];

                    continue;
                }
                $positions[] = [$added + 1200 * count($order), $date, $index];
            }
            sort($positions);
            array_push($options, ...array_slice($positions, 0, 3));
        }
        sort($options);
        $failure = null;
        foreach ($options as [, $date, $index]) {
            $order = $this->orders[$date];
            array_splice($order, $index, 0, [$id]);
            if ($this->accept($date, $order, $this->visits[$id]['mandatory'], $issue)) {
                return null;
            }
            // A budget problem is only the reason when the visit fits the timetable somewhere.
            if ($failure === null || ($issue['code'] ?? null) === 'optional_budget') {
                $failure = $issue;
            }
        }

        return $failure ?? $reason ?? ['code' => 'no_compatible_day'];
    }

    /** Make room for a must-visit place by removing as few optional visits as possible. */
    private function force(string $id): void
    {
        $issue = $this->insert($id);
        $optional = fn (string $date) => array_values(array_filter($this->orders[$date], fn ($other) => ! $this->visits[$other]['mandatory']));
        for ($removals = 1; $issue !== null && $removals <= 12; $removals++) {
            $tried = false;
            foreach (array_keys($this->orders) as $date) {
                $others = $optional($date);
                if (count($others) < $removals || $issue === null) {
                    continue;
                }
                $tried = true;
                $before = [$this->orders[$date], $this->results[$date]];
                usort($others, fn ($a, $b) => $this->rank[$b] <=> $this->rank[$a]);
                $kept = array_values(array_diff($before[0], array_slice($others, 0, $removals)));
                if (! $this->accept($date, $kept)) {
                    continue;
                }
                $attempt = $this->insert($id, [$date]);
                if ($attempt === null) {
                    $issue = null;
                } else {
                    [$this->orders[$date], $this->results[$date]] = $before;
                    $issue = $attempt['code'] === 'daily_visit_limit' ? $issue : $attempt;
                }
            }
            if (! $tried) {
                break;
            }
        }
        if ($issue !== null && $issue['code'] === 'optional_budget') {
            // The money may be tied up in optional visits on other days.
            $all = array_merge(...array_map($optional, array_keys($this->orders)));
            usort($all, fn ($a, $b) => $this->rank[$b] <=> $this->rank[$a]);
            foreach ($all as $other) {
                foreach ($this->orders as $date => $order) {
                    if (in_array($other, $order, true)) {
                        $this->accept($date, array_values(array_diff($order, [$other])));
                    }
                }
                $issue = $this->insert($id);
                if ($issue === null || $issue['code'] !== 'optional_budget') {
                    break;
                }
            }
        }
        if ($issue !== null) {
            $this->rejected[$id] = $issue['code'] === 'optional_budget' ? ['code' => 'must_visit_budget'] + $issue : $issue;
        }
    }

    /** Even out the days so a long stay does not have one full day and several empty ones. */
    private function balance(): void
    {
        $dates = array_keys(array_filter($this->days, fn ($day) => ! $day['rest'] && ! $day['transfer']));
        for ($move = 0; $move < 20; $move++) {
            usort($dates, fn ($a, $b) => count($this->orders[$b]) <=> count($this->orders[$a]) ?: strcmp($a, $b));
            $moved = false;
            foreach (array_reverse($dates) as $light) {
                $full = $dates[0] ?? null;
                if ($full === null || count($this->orders[$full]) - count($this->orders[$light]) < 2) {
                    break;
                }
                foreach (array_reverse($this->orders[$full]) as $id) {
                    $before = [$this->orders, $this->results];
                    if ($this->accept($full, array_values(array_diff($this->orders[$full], [$id]))) && $this->insert($id, [$light]) === null) {
                        $moved = true;
                        $this->moved++;
                        break 2;
                    }
                    [$this->orders, $this->results] = $before;
                }
            }
            if (! $moved) {
                break;
            }
        }
    }

    private function accept(string $date, array $order, bool $required = false, ?array &$issue = null): bool
    {
        $check = $this->check($date, $order);
        $issue = $check['issue'];
        if ($issue !== null) {
            return false;
        }
        $current = $this->results[$date]['cost'];
        $total = $this->cost() - $current + $check['cost'];
        $limit = $required ? $this->requiredLimit : $this->optionalLimit;
        if ($total > $limit && $check['cost'] > $current) {
            $issue = ['code' => 'optional_budget', 'day' => $date, 'required' => $total, 'available' => $limit];

            return false;
        }
        $this->orders[$date] = $order;
        $this->results[$date] = $check;

        return true;
    }

    private function check(string $date, array $order): array
    {
        $key = $date.'|'.implode('|', $order);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        if ($this->checks >= $this->maxChecks) {
            return ['issue' => ['code' => 'planning_limit'], 'cost' => 0, 'travel' => 0, 'events' => []];
        }
        $this->checks++;
        $result = $this->exact->optimize([
            'timezone' => $this->timezone, 'days' => [$date => $this->days[$date]], 'budget_minor' => PHP_INT_MAX,
            'visits' => array_intersect_key($this->visits, array_flip($order)),
        ], [$date => $order], $this->matrix);

        return $this->cache[$key] = [
            'issue' => $result['status'] === 'feasible' ? null : $result['reasons'][0],
            'cost' => $result['total_cost_minor'] ?? 0, 'travel' => $result['days'][$date]['travel_seconds'] ?? 0,
            'events' => $result['timeline'][$date] ?? [],
        ];
    }

    private function added(string $date, array $order, int $index, string $id): ?float
    {
        $at = fn (string $visit) => $this->visits[$visit]['location'];
        $before = $index === 0 ? $this->days[$date]['origin'] : $at($order[$index - 1]);
        $after = isset($order[$index]) ? $at($order[$index]) : $this->days[$date]['endpoint'];
        $in = $this->matrix->leg($before, $at($id));
        $out = $after === null ? ['seconds' => 0] : $this->matrix->leg($at($id), $after);
        $direct = $after === null ? ['seconds' => 0] : $this->matrix->leg($before, $after);

        return $in === null || $out === null ? null : $in['seconds'] + $out['seconds'] - ($direct['seconds'] ?? 0);
    }

    private function near(string $left, string $right): bool
    {
        [$a, $b] = [$this->visits[$left], $this->visits[$right]];

        return Haversine::kilometers($a['latitude'], $a['longitude'], $b['latitude'], $b['longitude']) <= (float) config('planner.replacement_radius_km');
    }
}
