<?php

namespace App\Services\Planning;

use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\TrekkingStage;
use App\Models\Trip;
use App\Services\Treks\TrekStopLocator;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day-by-day plans for trekking and hiking trips.
 *
 * The trip follows the stages of its chosen route: each available trip day takes the next route day,
 * the traveller's rest days become rest days where they are, and any extra days at the end become
 * spare days for weather or acclimatisation. Stage order is never changed. On high treks the first spare
 * day becomes an extra acclimatisation day at the first overnight at 3,400 m or more, unless the route
 * already rests there. Stage times come from the imported route (typical published itineraries,
 * unverified); no costs are estimated. Lodging, meals and a published package price are shown only from
 * an administrator-verified reference package, in its own currency, and are never added to estimates.
 */
final class TrekPlanner
{
    public const DIFFICULTY_RANK = ['easy' => 1, 'moderate' => 2, 'hard' => 3];

    private const ACCLIMATISE_FROM_M = 3400;

    private const SAFE_DAILY_GAIN_M = 500;

    public function __construct(private TrekStopLocator $stops) {}

    public const MAX_DAYS = 30;

    private const WALK_KPH = 3.0;

    private const JEEP_KPH = 25.0;

    private const FLIGHT_MINUTES = 45;

    public function capture(Trip $trip): array
    {
        $trip = $trip->fresh(['trekkingRoute.stages', 'user.preferences']);
        abort_unless($trip !== null, 409, 'The trip changed. Reload it before generating.');
        $route = $trip->trekkingRoute;
        $this->require($route !== null && $route->is_active && $route->stages->isNotEmpty(),
            'Choose a trekking or hiking route in trip settings.');
        $this->require($route->stages->every(fn ($stage) => $stage->from_latitude !== null && $stage->to_latitude !== null),
            "{$route->name} has stops without map positions. An administrator must place them before it can be planned.");
        $preferred = $trip->user?->preferences?->preferred_trek_difficulty;
        $this->require(! ($route->difficulty === 'hard' && $preferred === 'easy'),
            "{$route->name} is graded hard, but your profile asks for easy treks. Choose an easier route, or change your trek difficulty preference if you are prepared for long days at altitude.");
        $this->require($trip->timezone && in_array($trip->timezone, timezone_identifiers_list(), true), 'Choose a supported trip timezone.');
        $this->require($trip->start_date->diffInDays($trip->end_date) < self::MAX_DAYS, 'Trek plans support up to '.self::MAX_DAYS.' calendar days.');

        $overrides = DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->get()->keyBy('date');
        $zone = new DateTimeZone($trip->timezone);
        $end = new DateTimeImmutable($trip->end_date->toDateString(), $zone);
        $days = [];
        for ($date = new DateTimeImmutable($trip->start_date->toDateString(), $zone); $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $override = $overrides->get($key);
            $days[$key] = [
                'start' => substr($override->starts_at ?? $trip->daily_start_time ?? '07:00', 0, 5),
                'end' => substr($override->ends_at ?? $trip->daily_end_time ?? '17:00', 0, 5),
                'rest' => (bool) ($override->is_rest_day ?? false),
            ];
        }
        $needed = $route->dayCount();
        $available = count(array_filter($days, fn ($day) => ! $day['rest']));
        $this->require($available >= $needed, "{$route->name} takes {$needed} ".($needed === 1 ? 'day' : 'days')
            ." but the trip has {$available} available ".($available === 1 ? 'day' : 'days').' (rest days excluded). Stages are not shortened or merged, because that would make the ascent unsafe. Extend the dates or remove rest days.');
        [$reference, $referenceDays] = $this->reference($route);

        return [
            'kind' => 'trek', 'revision' => $trip->input_revision, 'timezone' => $trip->timezone, 'trip_type' => $trip->trip_type,
            'currency' => $trip->budget_currency ?: 'NPR', 'travelers' => (int) $trip->traveler_count, 'days' => $days,
            'route' => [
                'id' => $route->id, 'name' => $route->name, 'slug' => $route->slug, 'type' => $route->route_type,
                'max_altitude_m' => $route->max_altitude_m, 'permits' => $route->permit_notes, 'access' => $route->access_notes,
                'difficulty' => $route->difficulty, 'source_name' => $route->source_name, 'source_url' => $route->source_url,
            ],
            'preferred_difficulty' => $preferred,
            'package' => $reference === null ? null : [
                'name' => $reference->name, 'source_name' => $reference->source_name, 'source_url' => $reference->source_url,
                'price' => $reference->published_price, 'currency' => $reference->price_currency, 'basis' => $reference->price_basis,
                'accommodation' => $reference->accommodation_summary, 'meals' => $reference->meals_summary,
                'transport' => $reference->transport_summary, 'inclusions' => $reference->inclusions ?? [],
                'exclusions' => $reference->exclusions ?? [], 'verified_at' => $reference->last_verified_at?->toDateString(),
                'days' => $reference->stages->count(),
            ],
            'stages' => $route->stages->map(fn (TrekkingStage $stage) => [
                'id' => $stage->id, 'day' => $stage->day_number, 'mode' => $stage->travel_mode,
                'from' => $stage->from_name, 'to' => $stage->to_name,
                'from_point' => [$stage->from_latitude, $stage->from_longitude], 'to_point' => [$stage->to_latitude, $stage->to_longitude],
                'minutes' => $stage->walking_duration_minutes, 'distance_km' => $stage->distance_km,
                'geometry_source' => $stage->geometry_source ?? 'straight_line',
                'overnight_altitude_m' => $stage->overnight_altitude_m, 'max_altitude_m' => $stage->max_altitude_m,
                'note' => $stage->stage_notes,
                'title' => $stage->title,
                'accommodation' => $stage->accommodation ?? $referenceDays[$stage->id]['accommodation'] ?? null,
                'meals' => $stage->meals ?? $referenceDays[$stage->id]['meals'] ?? null,
            ])->values()->all(),
        ];
    }

    public function plan(array $input): array
    {
        $zone = new DateTimeZone($input['timezone']);
        $routeDays = collect($input['stages'])->groupBy('day')->sortKeys()->values()->all();
        $diagnostics = ['reasons' => [], 'omissions' => [], 'assumptions' => [
            'Stages, walking times and altitudes follow a typical published itinerary for '.$input['route']['name'].'. They are not verified; confirm conditions, lodges and transport locally.',
            'Solid map lines follow mapped walking paths or roads from OpenStreetMap; dashed lines are straight-line estimates between stops, not walkable paths.',
            'Costs are not estimated for treks: permits, lodging, food, guides, porters and transport to the trailhead are extra.'
                .($input['route']['permits'] ? ' Permits: '.$input['route']['permits'] : ''),
        ]];
        if (($input['route']['max_altitude_m'] ?? 0) >= 3000) {
            $diagnostics['assumptions'][] = 'This route goes above 3,000 m. Ascend slowly, keep spare days for acclimatisation and descend if altitude sickness symptoms appear.';
        }
        foreach ($this->ascentWarnings($routeDays) as $warning) {
            $diagnostics['assumptions'][] = $warning;
        }
        if (($input['preferred_difficulty'] ?? null) !== null && isset(self::DIFFICULTY_RANK[$input['route']['difficulty'] ?? ''])
            && self::DIFFICULTY_RANK[$input['route']['difficulty']] > self::DIFFICULTY_RANK[$input['preferred_difficulty']]) {
            $diagnostics['assumptions'][] = 'Difficulty: this route is graded '.$input['route']['difficulty'].', above the '.$input['preferred_difficulty'].' level in your profile. Train for long walking days before you go.';
        }
        if ($package = ($input['package'] ?? null)) {
            $diagnostics['assumptions'][] = 'Lodging and meals shown on each day come from the published itinerary of '.$package['name'].' ('.$package['source_name'].'), checked by an administrator'
                .($package['verified_at'] ? ' on '.$package['verified_at'] : '').'. They describe that package; on an independent trek, lodges and meals are arranged and paid locally.';
        }

        $timeline = $days = $points = [];
        $next = 0;
        $location = $input['stages'][0]['from'];
        $locationPoint = $input['stages'][0]['from_point'];
        $points[$this->pointKey($location)] = $this->point($location, $locationPoint);
        $walkingSeconds = 0;
        $meters = 0;
        $spare = count(array_filter($input['days'], fn ($day) => ! $day['rest'])) - count($routeDays);
        $acclimatiseAfter = $spare > 0 && ($input['route']['type'] ?? 'trek') === 'trek' ? $this->acclimatisationPoint($routeDays) : null;
        foreach ($input['days'] as $date => $window) {
            $clock = (new DateTimeImmutable($date.' '.$window['start'], $zone))->getTimestamp();
            $limit = (new DateTimeImmutable($date.' '.$window['end'], $zone))->getTimestamp();
            $extraAcclimatisation = ! $window['rest'] && $acclimatiseAfter !== null && $next === $acclimatiseAfter + 1;
            if ($extraAcclimatisation) {
                $acclimatiseAfter = null;
            }
            $stages = (! $window['rest'] && ! $extraAcclimatisation && $next < count($routeDays)) ? $routeDays[$next++]->all() : [];
            $events = [];
            $routeDay = $stages ? $next : null;
            if ($stages === [] || collect($stages)->every(fn ($stage) => $stage['mode'] === 'rest')) {
                $label = match (true) {
                    $stages !== [] => 'Rest and acclimatisation day at '.$location,
                    $window['rest'] => 'Rest day at '.$location,
                    $extraAcclimatisation => 'Extra acclimatisation day at '.$location.' (a spare day from your trip length)',
                    default => 'Spare day at '.$location.' (weather, acclimatisation or travel delays)',
                };
                $events[] = ['type' => 'rest', 'label' => $label, 'start' => $clock, 'end' => $limit,
                    'stage' => $stages[0]['id'] ?? null, 'at' => $location];
                $title = $label;
            } else {
                $events[] = ['type' => 'start', 'label' => $location, 'start' => $clock, 'end' => $clock];
                foreach ($stages as $stage) {
                    if ($stage['mode'] === 'rest') {
                        continue;
                    }
                    $seconds = $this->seconds($stage);
                    $events[] = ['type' => 'stage', 'stage' => $stage['id'], 'mode' => $stage['mode'], 'from' => $stage['from'],
                        'to' => $stage['to'], 'start' => $clock, 'end' => $clock + $seconds];
                    $clock += $seconds;
                    $location = $stage['to'];
                    $points[$this->pointKey($location)] ??= $this->point($location, $stage['to_point']);
                    $walkingSeconds += $stage['mode'] === 'walk' ? $seconds : 0;
                    $meters += (int) round(($stage['distance_km'] ?? 0) * 1000);
                }
                // Name every stop on short days so loops (out and back) read sensibly.
                $moving = collect($stages)->where('mode', '!=', 'rest')->values();
                $names = [$moving[0]['from'], ...$moving->pluck('to')->all()];
                $title = implode(' → ', count($names) <= 4 ? $names : [$names[0], end($names)]);
                if ($clock > $limit) {
                    $diagnostics['omissions'][] = ['code' => 'long_stage_day', 'date' => $date,
                        'message' => "Route day {$routeDay} usually takes longer than the {$window['start']}–{$window['end']} window. Start earlier that day."];
                }
            }
            $last = $stages ? end($stages) : null;
            $days[$date] = $window + ['route_day' => $routeDay, 'title' => $title, 'overnight' => $location,
                'overnight_altitude_m' => $last['overnight_altitude_m'] ?? null,
                'max_altitude_m' => $stages ? (collect($stages)->max(fn ($stage) => max((int) $stage['max_altitude_m'], (int) $stage['overnight_altitude_m'])) ?: null) : null,
                'accommodation' => $last['accommodation'] ?? null, 'meals' => $last['meals'] ?? null,
                'published_title' => $last['title'] ?? null];
            $timeline[$date] = $events;
        }

        return [
            'status' => 'succeeded', 'kind' => 'trek', 'diagnostics' => $diagnostics, 'timeline' => $timeline,
            'days' => $days, 'points' => $points,
            'validation' => ['total_cost_minor' => 0, 'walking_seconds' => $walkingSeconds, 'mapped_meters' => $meters],
        ];
    }

    /**
     * The verified reference or published travel package for a route (the route itself when it is one), with its lodging and
     * meals matched to the route's stages by overnight stop, keeping published order.
     */
    private function reference(TrekkingRoute $route): array
    {
        if ($route->isWebReference()) {
            return [$route->isVerified() ? $route : null, []];
        }
        $package = TrekkingRoute::where('linked_route_id', $route->id)->where('source_type', 'web_reference')
            ->where('readiness_status', 'verified')->with('stages')->orderBy('id')->first()
            ?? TravelPackage::visible()->where('linked_route_id', $route->id)->with('stages')->orderBy('id')->first();
        if ($package === null) {
            return [null, []];
        }
        $days = $package->stages->values();
        $pointer = 0;
        $matched = [];
        foreach ($route->stages as $stage) {
            $key = $this->stops->key($stage->to_name);
            for ($i = $pointer; $i < $days->count(); $i++) {
                if ($key !== null && $this->stops->key($days[$i]->to_name) === $key) {
                    $matched[$stage->id] = ['accommodation' => $days[$i]->accommodation, 'meals' => $days[$i]->meals];
                    $pointer = $i + 1;
                    break;
                }
            }
        }

        return [$package, $matched];
    }

    /**
     * Index of the route day after which an extra acclimatisation day belongs: the first overnight at
     * 3,400 m or more, unless the route already rests on that day or the next one.
     */
    private function acclimatisationPoint(array $routeDays): ?int
    {
        foreach ($routeDays as $index => $stages) {
            $stages = collect($stages);
            if ((int) $stages->last()['overnight_altitude_m'] < self::ACCLIMATISE_FROM_M) {
                continue;
            }
            $resting = fn ($day) => $day !== null && collect($day)->every(fn ($stage) => $stage['mode'] === 'rest');

            return $resting($stages) || $resting($routeDays[$index + 1] ?? null) ? null : $index;
        }

        return null;
    }

    /** Route days that gain more than 500 m of sleeping altitude above 3,000 m. */
    private function ascentWarnings(array $routeDays): array
    {
        $warnings = [];
        $previous = null;
        foreach ($routeDays as $index => $stages) {
            $overnight = collect($stages)->last()['overnight_altitude_m'] ?? null;
            if ($overnight !== null && $previous !== null && $overnight > 3000 && $overnight - $previous > self::SAFE_DAILY_GAIN_M) {
                $warnings[] = 'Altitude: route day '.($index + 1).' raises the sleeping altitude by '.number_format($overnight - $previous)
                    .' m to '.number_format($overnight).' m. Above 3,000 m about '.self::SAFE_DAILY_GAIN_M.' m a day is the usual guide; watch for altitude sickness and add a rest day if anyone feels unwell.';
            }
            $previous = $overnight ?? $previous;
        }

        return $warnings;
    }

    /** Typical stage time, or an estimate from distance when the route data has none. */
    public function seconds(array $stage): int
    {
        if ($stage['minutes']) {
            return $stage['minutes'] * 60;
        }
        if ($stage['mode'] === 'flight') {
            return self::FLIGHT_MINUTES * 60;
        }
        $km = $stage['distance_km'] ?? $this->km($stage['from_point'], $stage['to_point']) * 1.4;
        $kph = $stage['mode'] === 'jeep' ? self::JEEP_KPH : self::WALK_KPH;

        return max(1800, (int) round($km / $kph * 3600 / 900) * 900);
    }

    public function pointKey(string $name): string
    {
        return 'trek-'.substr(sha1($name), 0, 12);
    }

    private function point(string $label, array $point): array
    {
        return ['label' => $label, 'latitude' => $point[0], 'longitude' => $point[1], 'destination' => null];
    }

    private function km(array $a, array $b): float
    {
        $dLat = deg2rad($b[0] - $a[0]);
        $dLng = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($h), sqrt(1 - $h));
    }

    private function require(bool $satisfied, string $message): void
    {
        if (! $satisfied) {
            throw ValidationException::withMessages(['generation' => $message]);
        }
    }
}
