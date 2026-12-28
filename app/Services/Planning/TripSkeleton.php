<?php

namespace App\Services\Planning;

use App\Algorithms\ScheduleOptimizer;
use App\Data\DirectedTravelMatrix;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The frame of a trip before any visit is chosen: which destination each day belongs to, where it starts and ends,
 * which days are spent travelling between destinations, and the segments that are scheduled separately.
 */
final class TripSkeleton
{
    private array $input;

    private array $days;

    private array $points;

    private array $notes;

    /** @var list<string> Notes the traveller must see before relying on the plan. */
    private array $warnings;

    private DirectedTravelMatrix $matrix;

    public function __construct(private SegmentTravelMatrix $travel, private ScheduleOptimizer $scheduler) {}

    /**
     * @return array{reasons: list<array>, notes?: list<string>, days?: array, points?: array, segments?: list<array>, evidence?: array, source?: array, baseline?: array<string, int>}
     *                                                                                                                                                                                  baseline is the transport cost of each day without any visit.
     */
    public function build(array $input): array
    {
        $this->input = $input;
        $this->points = $input['points'];
        $this->days = $this->notes = $this->warnings = [];
        $blocks = $this->blocks();
        foreach (array_keys($blocks) as $region) {
            $center = $input['destinations'][$region];
            if ($center['latitude'] === null || $center['longitude'] === null) {
                return ['reasons' => [['code' => 'overnight_coordinates', 'destination' => $region]]];
            }
            $this->points[$region] = array_replace($center, ['label' => $center['label'].' centre', 'destination' => $region]);
        }
        // A short trip fits one request with all its places. Otherwise only the bases are compared here.
        $bases = count($input['days']) <= (int) config('planner.segment_max_days')
            && count($this->points) <= (int) config('geographic.max_matrix_points')
            ? $this->points : array_intersect_key($this->points, ['start' => true, 'finish' => true] + $blocks);
        [$evidence, $source] = $this->travel->legs($input, $bases, $input['days']);
        $this->matrix = $this->travel->matrix($evidence, $source);

        $location = 'start';
        $segments = [];
        foreach ($blocks as $region => $dates) {
            $issue = $this->block($region, $dates, $location, $region === array_key_last($blocks));
            if ($issue !== null) {
                return ['reasons' => [$issue]];
            }
            $location = $this->days[end($dates)]['endpoint'];
            $parts = (int) ceil(count($dates) / max(1, (int) config('planner.segment_max_days')));
            foreach (array_chunk($dates, (int) ceil(count($dates) / $parts)) as $chunk) {
                $segments[] = ['destination' => $region, 'dates' => $chunk];
            }
        }

        $evidence = $this->travel->splitLegs($evidence, $this->days);
        $matrix = $this->travel->matrix($evidence, $source);
        $baseline = [];
        foreach ($this->days as $date => $day) {
            $empty = $this->scheduler->withoutRepairs()->optimize(['timezone' => $input['timezone'], 'days' => [$date => $day],
                'budget_minor' => PHP_INT_MAX], [], $matrix);
            if ($empty['status'] !== 'feasible') {
                return ['reasons' => $empty['reasons']];
            }
            $baseline[$date] = $empty['total_cost_minor'];
        }

        return ['reasons' => [], 'notes' => $this->notes, 'warnings' => $this->warnings, 'days' => $this->days, 'points' => $this->points,
            'segments' => $segments, 'evidence' => $evidence, 'source' => $source, 'baseline' => $baseline];
    }

    /**
     * Planning days per destination: at least one each, then more for destinations with more suitable places.
     * The square root keeps one large city from taking nearly all the days.
     *
     * @param  array<string, int>  $places
     * @return array<string, int>
     */
    public static function allocate(int $days, array $places): array
    {
        $share = array_fill_keys(array_keys($places), 1);
        for ($left = $days - count($places); $left > 0; $left--) {
            $best = null;
            foreach ($places as $region => $count) {
                $value = sqrt(max(1, $count)) / $share[$region];
                if ($best === null || $value > $best[1]) {
                    $best = [$region, $value];
                }
            }
            $share[$best[0]]++;
        }

        return $share;
    }

    /** Destinations in trip order, each with a continuous run of dates. Rest days stay with the days before them. */
    private function blocks(): array
    {
        $regions = array_keys($this->input['destinations']);
        $planning = count(array_filter($this->input['days'], fn ($day) => ! $day['rest']));
        $share = $this->input['destination_days'] ?? self::allocate($planning, array_fill_keys($regions, 1));
        $order = array_merge(...array_map(fn ($region) => array_fill(0, $share[$region], $region), $regions));
        $blocks = [];
        $region = $regions[0];
        foreach ($this->input['days'] as $date => $day) {
            if (! $day['rest']) {
                $region = array_shift($order) ?? $region;
            }
            $blocks[$region][] = $date;
        }

        return $blocks;
    }

    /** Fill the days of one destination, including the journey there and, for the last one, the journey onwards. */
    private function block(string $region, array $dates, string $from, bool $last): ?array
    {
        $open = array_values(array_filter($dates, fn ($date) => ! $this->input['days'][$date]['rest']));
        $lastDate = array_key_last($this->input['days']);
        $target = $last && ($this->input['endpoint'] !== null || end($open) === $lastDate) ? $this->input['endpoint'] : $region;
        $arrive = $this->seconds($from, $region);
        if ($arrive === null) {
            return ['code' => 'unreachable_leg', 'from' => $from, 'to' => $region];
        }
        $leave = $target === null ? 0 : $this->seconds($region, $target);
        if ($leave === null) {
            $this->dropReturn($target, null);
            [$target, $leave] = [$region, 0];
        }

        $journeys = [];
        if (count($open) === 1) {
            // One day with a long journey only makes sense with time left for a visit.
            $stay = 60 * (int) config('planner.transfer.stay_minutes');
            $journey = fn (int $seconds) => $seconds >= 60 * (int) config('planner.transfer.day_minutes') ? $seconds + $stay : $seconds;
            // With a return the same day, coming back later is better than leaving before the chosen departure.
            // One way, an earlier start is better: it reaches the destination while places are open.
            $window = $this->fit($open[0], $journey($arrive + $leave), false, true);
            if ($window === null && $leave > 0) {
                $this->dropReturn($target, $leave);
                [$target, $leave] = [$region, 0];
            }
            $window ??= $this->fit($open[0], $journey($arrive)) ?? $this->fit($open[0], $arrive) ?? $this->fit($open[0], $arrive, true);
            if ($window === null) {
                return $this->tooLong($from, $region, $arrive, 1);
            }
            $journeys[$open[0]] = ['window' => $window, 'seconds' => $arrive + $leave, 'origin' => $from, 'endpoint' => $target, 'single' => true];
        } else {
            $spare = count($open) - 1;
            $journey = $this->journey($from, $region, $arrive, array_slice($open, 0, $spare), true);
            if ($journey === null) {
                return $this->tooLong($from, $region, $arrive, $spare);
            }
            $journeys = $journey;
            $free = array_slice($open, count($journey));
            if ($leave > 0) {
                // Prefer the last free days; a journey of several days counts back from the final date.
                $back = null;
                for ($parts = 1; $parts <= count($free) && $back === null; $parts++) {
                    $back = $this->journey($region, $target, $leave, array_slice($free, -$parts), false, $parts);
                }
                if ($back === null) {
                    $this->dropReturn($target, $leave);
                    $target = $region;
                } else {
                    $journeys += $back;
                }
            } elseif ($target !== $region) {
                $journeys[end($open)] = ['window' => null, 'seconds' => 0, 'origin' => $region, 'endpoint' => $target];
            }
        }

        $location = $from;
        foreach ($dates as $date) {
            $location = $this->day($date, $region, $location, $journeys[$date] ?? null, count($open) > 1);
        }

        return null;
    }

    private function day(string $date, string $region, string $location, ?array $journey, bool $room): ?string
    {
        $day = $this->input['days'][$date];
        if ($day['rest']) {
            $this->days[$date] = $day + ['origin' => $location, 'endpoint' => $location, 'destination' => null,
                'max_visits' => 0, 'breaks' => [], 'transfer' => false];

            return $location;
        }
        $limits = config('planner.pace_max_visits');
        $visits = (int) ($limits[$this->input['pace']] ?? $limits['balanced']);
        $window = $journey['window'] ?? null;
        $changed = $window !== null && [$day['start'], $day['end']] !== [$window['start'], $window['end']];
        $transfer = $changed || ($journey !== null && $journey['seconds'] >= 60 * (int) config('planner.transfer.day_minutes'));
        $break = $this->duration($date, $day) >= 6 * 3600;
        if ($transfer) {
            $day = array_replace($day, ['start' => $window['start'], 'end' => $window['end']]);
            $break = $window['break'];
            $names = $this->label($journey['via']['from'] ?? $journey['origin']).' → '
                .(empty($journey['single']) || $journey['endpoint'] === $region || $journey['endpoint'] === null ? '' : $this->label($region).' → ')
                .$this->label($journey['via']['to'] ?? $journey['endpoint'] ?? $region);
            $note = 'Travel day: '.$names.', about '.$this->hours($journey['seconds']).' on the road'
                .(isset($journey['via']) ? " (part {$journey['via']['part']} of {$journey['via']['parts']})" : '').'.'
                .($changed ? " It runs {$day['start']}–{$day['end']} because the journey does not fit your usual hours." : '');
            $this->notes[] = (new DateTimeImmutable($date))->format('M j').': '.$note;
            $visits = match (true) {
                isset($journey['via']) => 0,
                ! $room => $visits,
                // An intercity bus runs between town centres, and its fare covers only that journey.
                in_array($this->input['mode']['code'] ?? null, ['public-bus', 'sumo-jeep'], true) => 0,
                default => min($visits, (int) config('planner.transfer.max_visits')),
            };
        }
        $breaks = [];
        // Without a visit the day is one journey, and its window already leaves time to rest.
        // Nor does a journey need a second meal when it already stops for one.
        if ($break && $visits > 0 && ! ($transfer && empty($journey['single']) && $this->stopsToEat($journey))) {
            $start = new DateTimeImmutable($day['start']);
            $end = new DateTimeImmutable($day['end']);
            // A long journey decides when there is time to eat; other days keep the usual hours when they cover them.
            $breaks['rest'] = ($transfer ? null : self::mealWindow($day)) ?? [
                'earliest' => $transfer && (! empty($journey['single']) || $journey['origin'] === $region) ? $day['start'] : $start->modify('+2 hours')->format('H:i'),
                'latest' => $transfer ? $day['end'] : $end->modify('-1 hour')->format('H:i'),
                'seconds' => $this->mealSeconds(), 'cost_minor' => 0];
        }
        $endpoint = $journey === null ? $region : $journey['endpoint'];
        $this->days[$date] = $day + ['origin' => $location, 'endpoint' => $endpoint, 'destination' => $region,
            'max_visits' => $visits, 'breaks' => $breaks, 'transfer' => $transfer]
            + (empty($journey['single']) ? [] : ['single' => true])
            + (isset($note) ? ['note' => $note] : []) + (isset($journey['via']) ? ['via' => $journey['via']] : []);

        return $endpoint;
    }

    /** One day per part. Null when the dates cannot hold the journey. */
    private function journey(string $from, string $to, int $seconds, array $dates, bool $arriving, ?int $only = null): ?array
    {
        for ($parts = $only ?? 1; $parts <= ($only ?? count($dates)); $parts++) {
            $windows = [];
            foreach (array_slice($dates, 0, $parts) as $date) {
                $windows[$date] = $this->fit($date, (int) ceil($seconds / $parts));
            }
            if (! in_array(null, $windows, true)) {
                return $this->parts($from, $to, $seconds, $windows);
            }
        }
        if ($arriving && $dates) {
            // No spare days: one very long travel day is still better than no plan.
            $window = $this->fit($dates[0], $seconds, true);

            return $window === null ? null : $this->parts($from, $to, $seconds, [$dates[0] => $window]);
        }

        return null;
    }

    private function parts(string $from, string $to, int $seconds, array $windows): array
    {
        $parts = count($windows);
        $origin = $from;
        $journey = [];
        $number = 0;
        foreach ($windows as $date => $window) {
            $number++;
            $endpoint = $number === $parts ? $to : "via-{$from}-{$to}-{$number}";
            if ($endpoint !== $to) {
                $share = $number / $parts;
                $at = fn (string $axis) => round((1 - $share) * (float) $this->points[$from][$axis] + $share * (float) $this->points[$to][$axis], 7);
                $this->points[$endpoint] = ['label' => 'Overnight stop '.($parts > 2 ? $number.' ' : '').'on the way to '.$this->label($to), 'latitude' => (string) $at('latitude'),
                    'longitude' => (string) $at('longitude'), 'destination' => null, 'via' => true];
            }
            $journey[$date] = ['window' => $window, 'seconds' => (int) ceil($seconds / $parts), 'origin' => $origin, 'endpoint' => $endpoint]
                + ($parts > 1 ? ['via' => ['from' => $from, 'to' => $to, 'part' => $number, 'parts' => $parts, 'fare_date' => array_key_first($windows)]] : []);
            $origin = $endpoint;
        }

        return $journey;
    }

    /** The traveller's own hours when the journey fits, otherwise the smallest extension that holds it. */
    private function fit(string $date, int $seconds, bool $longest = false, bool $keepStart = false): ?array
    {
        $day = $this->input['days'][$date];
        $duration = $this->duration($date, $day);
        $break = $duration >= 6 * 3600 || $seconds >= 6 * 3600;
        $short = $seconds + ($break ? $this->mealSeconds() : 0) - $duration;
        if ($short <= 0) {
            return ['start' => $day['start'], 'end' => $day['end'], 'break' => $break];
        }
        $minutes = fn (string $time) => 60 * (int) substr($time, 0, 2) + (int) substr($time, 3, 2);
        $start = $minutes($day['start']);
        $end = $minutes($day['end']);
        if ($end <= $start) {
            return null;
        }
        $limits = config('planner.transfer');
        $first = min($start, $longest ? 30 : $minutes($limits['start']));
        $latest = max($end, $longest ? min(1439, 30 + (int) $limits['max_minutes']) : $minutes($limits['end']));
        $need = (int) (ceil($short / 900) * 15);
        if ($need > $start - $first + $latest - $end) {
            // Rest at the destination instead of losing the journey.
            $need = (int) (ceil(($seconds - $duration) / 900) * 15);
            $break = false;
            if ($need > $start - $first + $latest - $end) {
                return null;
            }
        }
        $earlier = max(0, min($keepStart ? $need - ($latest - $end) : $need, $start - $first));
        $start -= $earlier;
        $end += max(0, $need - $earlier);
        $time = fn (int $value) => sprintf('%02d:%02d', intdiv($value, 60), $value % 60);

        return ['start' => $time($start), 'end' => $time($end), 'break' => $break];
    }

    /** The midday meal of a day whose hours cover it, or null. */
    public static function mealWindow(array $day): ?array
    {
        $meal = config('planner.meal');
        $from = max($day['start'], $meal['from']);
        $until = min($day['end'], $meal['until']);
        $minutes = fn (string $time) => 60 * (int) substr($time, 0, 2) + (int) substr($time, 3, 2);

        return $day['end'] <= $day['start'] || $minutes($until) - $minutes($from) < 2 * $meal['minutes'] ? null
            : ['earliest' => $from, 'latest' => $until, 'seconds' => 60 * $meal['minutes'], 'cost_minor' => 0];
    }

    private function stopsToEat(array $journey): bool
    {
        return in_array('pause', array_column($this->matrix->leg($journey['origin'], $journey['endpoint'])['stops'] ?? [], 'kind'), true);
    }

    private function mealSeconds(): int
    {
        return 60 * (int) config('planner.meal.minutes');
    }

    private function duration(string $date, array $day): int
    {
        $zone = new DateTimeZone($this->input['timezone']);
        $end = new DateTimeImmutable($date.' '.$day['end'], $zone);
        if ($day['end'] < $day['start']) {
            $end = $end->modify('+1 day');
        }

        return max(0, $end->getTimestamp() - (new DateTimeImmutable($date.' '.$day['start'], $zone))->getTimestamp());
    }

    private function seconds(string $from, string $to): ?int
    {
        $leg = $this->matrix->leg($from, $to);

        return $leg === null ? null : (int) ceil($leg['seconds']);
    }

    private function dropReturn(string $target, ?int $seconds): void
    {
        $this->notes[] = $this->warnings[] = 'The journey to '.$this->label($target).($seconds === null
            ? ' has no supported route, so it is not in this plan.'
            : ' takes about '.$this->hours($seconds).' and does not fit your dates, so it is not in this plan.')
            .' The itinerary ends at your last destination. Add a day to include it.';
    }

    private function tooLong(string $from, string $to, int $seconds, int $days): array
    {
        return ['code' => 'transfer_too_long', 'from' => $from, 'to' => $to,
            'message' => 'This journey takes about '.$this->hours($seconds).' and does not fit '
                .($days === 1 ? 'one travel day' : "{$days} travel days").'. Add days or choose a faster way to travel.'];
    }

    private function label(string $id): string
    {
        return $this->input['destinations'][$id]['label'] ?? $this->points[$id]['label'] ?? $id;
    }

    private function hours(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);

        return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
    }
}
