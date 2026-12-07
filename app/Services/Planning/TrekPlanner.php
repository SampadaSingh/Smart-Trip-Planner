<?php

namespace App\Services\Planning;

use App\Models\TrekkingStage;
use App\Models\Trip;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day-by-day plans for trekking and hiking trips.
 *
 * The trip follows the stages of its chosen route: each available trip day takes the next route day,
 * the traveller's rest days become rest days where they are, and any extra days at the end become
 * spare days for weather or acclimatisation. Stage times come from the imported route (typical published
 * itineraries, unverified); no costs are estimated.
 */
final class TrekPlanner
{
    public const MAX_DAYS = 30;

    private const WALK_KPH = 3.0;

    private const JEEP_KPH = 25.0;

    private const FLIGHT_MINUTES = 45;

    public function capture(Trip $trip): array
    {
        $trip = $trip->fresh(['trekkingRoute.stages']);
        abort_unless($trip !== null, 409, 'The trip changed. Reload it before generating.');
        $route = $trip->trekkingRoute;
        $this->require($route !== null && $route->is_active && $route->stages->isNotEmpty(),
            'Choose a trekking or hiking route in trip settings.');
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
            ." but the trip has {$available} available ".($available === 1 ? 'day' : 'days').' (rest days excluded). Extend the dates or remove rest days.');

        return [
            'kind' => 'trek', 'revision' => $trip->input_revision, 'timezone' => $trip->timezone, 'trip_type' => $trip->trip_type,
            'currency' => $trip->budget_currency ?: 'NPR', 'travelers' => (int) $trip->traveler_count, 'days' => $days,
            'route' => [
                'id' => $route->id, 'name' => $route->name, 'slug' => $route->slug, 'type' => $route->route_type,
                'max_altitude_m' => $route->max_altitude_m, 'permits' => $route->permit_notes, 'access' => $route->access_notes,
            ],
            'stages' => $route->stages->map(fn (TrekkingStage $stage) => [
                'id' => $stage->id, 'day' => $stage->day_number, 'mode' => $stage->travel_mode,
                'from' => $stage->from_name, 'to' => $stage->to_name,
                'from_point' => [$stage->from_latitude, $stage->from_longitude], 'to_point' => [$stage->to_latitude, $stage->to_longitude],
                'minutes' => $stage->walking_duration_minutes, 'distance_km' => $stage->distance_km,
                'geometry_source' => $stage->geometry_source ?? 'straight_line',
                'overnight_altitude_m' => $stage->overnight_altitude_m, 'max_altitude_m' => $stage->max_altitude_m,
                'note' => $stage->stage_notes,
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

        $timeline = $days = $points = [];
        $next = 0;
        $location = $input['stages'][0]['from'];
        $locationPoint = $input['stages'][0]['from_point'];
        $points[$this->pointKey($location)] = $this->point($location, $locationPoint);
        $walkingSeconds = 0;
        $meters = 0;
        foreach ($input['days'] as $date => $window) {
            $clock = (new DateTimeImmutable($date.' '.$window['start'], $zone))->getTimestamp();
            $limit = (new DateTimeImmutable($date.' '.$window['end'], $zone))->getTimestamp();
            $stages = (! $window['rest'] && $next < count($routeDays)) ? $routeDays[$next++]->all() : [];
            $events = [];
            $routeDay = $stages ? $next : null;
            if ($stages === [] || collect($stages)->every(fn ($stage) => $stage['mode'] === 'rest')) {
                $label = match (true) {
                    $stages !== [] => 'Rest and acclimatisation day at '.$location,
                    $window['rest'] => 'Rest day at '.$location,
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
            $days[$date] = $window + ['route_day' => $routeDay, 'title' => $title, 'overnight' => $location,
                'overnight_altitude_m' => $stages ? end($stages)['overnight_altitude_m'] : null];
            $timeline[$date] = $events;
        }

        return [
            'status' => 'succeeded', 'kind' => 'trek', 'diagnostics' => $diagnostics, 'timeline' => $timeline,
            'days' => $days, 'points' => $points,
            'validation' => ['total_cost_minor' => 0, 'walking_seconds' => $walkingSeconds, 'mapped_meters' => $meters],
        ];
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
