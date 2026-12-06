<?php

namespace App\Services\Planning;

use App\Models\Attraction;
use App\Models\TransportRate;
use App\Models\TransportRouteFare;
use App\Models\Trip;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ItineraryInput
{
    public const MAX_DAYS = 14;

    public function __construct(private PlanningSnapshotFactory $factory, private PlanningReadinessService $readiness) {}

    public function capture(Trip $trip, array $includeAttractionIds = []): array
    {
        [$trip, $overrides, $preference, $rates, $officialFares] = DB::transaction(function () use ($trip) {
            $trip = $trip->fresh(['destinations', 'primaryDestination', 'interests', 'transportModes',
                'attractions.destination', 'attractions.category', 'attractions.tags',
                'attractions.weeklyHours', 'attractions.dateExceptions']);
            abort_unless($trip !== null, 409, 'The trip changed. Reload it before generating.');
            $destinations = $trip->destinations->modelKeys() ?: array_filter([$trip->destination_id]);
            $selectedMode = $trip->transportModes->firstWhere('id', $trip->primary_transport_mode_id)
                ?? ($trip->transportModes->count() === 1 ? $trip->transportModes->first() : null);
            $primaryModeId = $selectedMode?->id;
            $rates = TransportRate::query()->where('transport_mode_id', $primaryModeId)
                ->where('is_active', true)->whereNotNull('verified_at')
                ->where(fn ($query) => $query->whereNull('destination_id')->orWhereIn('destination_id', $destinations))
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<', $trip->end_date->addDay()->toDateString()))
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $trip->start_date->toDateString()))
                ->orderBy('id')->limit(257)->get();
            $bus = $trip->transportModes->firstWhere('id', $primaryModeId);
            $bus = $bus?->mode_code === 'public-bus' ? $bus : null;
            $names = $trip->destinations->isNotEmpty() ? $trip->destinations->pluck('name') : collect([$trip->primaryDestination?->name])->filter();
            $keys = $names->map(fn ($name) => DotmFareImporter::key($name))->all();
            $officialFares = $bus === null ? collect() : TransportRouteFare::where('transport_mode_id', $bus->id)
                ->where('validity_status', 'confirmed')->where('is_active', true)
                ->whereIn('origin_key', $keys)->whereIn('destination_key', $keys)
                ->where('effective_from', '<=', $trip->end_date->toDateString())
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $trip->start_date->toDateString()))
                ->orderBy('id')->limit(257)->get();

            return [
                $trip,
                DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->get()->keyBy('date'),
                DB::table('trip_preferences')->where('trip_id', $trip->id)->value('indoor_outdoor_preference'),
                $rates,
                $officialFares,
            ];
        });

        $mode = $trip->transportModes->firstWhere('id', $trip->primary_transport_mode_id)
            ?? ($trip->transportModes->count() === 1 ? $trip->transportModes->first() : null);
        $this->require((bool) $mode?->isSupported(), 'Choose a supported transport mode for itinerary planning.');
        $this->require(in_array($trip->trip_type, ['city', 'intercity'], true), 'Choose a city or intercity road trip to generate an itinerary.');
        $this->require($trip->budget_amount !== null, 'Enter a trip budget in trip settings.');
        $this->require(array_key_exists($trip->budget_currency ?? '', config('travel.currencies')), 'Choose a supported budget currency.');
        $this->require($trip->start_latitude !== null && $trip->start_longitude !== null, 'Search for your starting location in trip settings and select a result.');
        $this->require($trip->route_type === 'return_to_start' || $trip->end_latitude !== null || blank($trip->end_location_text),
            'Set coordinates for the named end location or clear it to leave the route open.');
        $this->require($trip->timezone && in_array($trip->timezone, timezone_identifiers_list(), true), 'Choose a supported trip timezone.');
        $this->require($trip->start_date->diffInDays($trip->end_date) < self::MAX_DAYS, 'Generation supports up to 14 calendar days.');
        $this->require($rates->count() <= 256, 'Too many reviewed fares match these trip settings. Narrow the trip dates or ask the catalog administrator to review the fares.');
        $this->require($officialFares->count() <= 256, 'Too many confirmed bus route fares match these destinations.');

        $zone = new DateTimeZone($trip->timezone);
        $from = new DateTimeImmutable($trip->start_date->toDateString(), $zone);
        $end = new DateTimeImmutable($trip->end_date->toDateString(), $zone);
        $days = [];
        for ($date = $from; $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $override = $overrides->get($key);
            $days[$key] = [
                'start' => substr($override->starts_at ?? $trip->daily_start_time, 0, 5),
                'end' => substr($override->ends_at ?? $trip->daily_end_time, 0, 5),
                'rest' => (bool) ($override->is_rest_day ?? false),
            ];
            foreach (['start', 'end'] as $edge) {
                $local = $key.' '.$days[$key][$edge];
                $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $local, $zone);
                $this->require($instant !== false && $instant->format('Y-m-d H:i') === $local, "Use a valid local planning window for {$key}.");
            }
        }
        $planningDays = count(array_filter($days, fn ($day) => ! $day['rest']));
        $this->require($planningDays > 0, 'Keep at least one day available for planning.');
        $destinations = $trip->destinations->isNotEmpty() ? $trip->destinations : collect([$trip->primaryDestination])->filter();
        $this->require($destinations->isNotEmpty() && $destinations->every->is_active, 'Choose active trip destinations.');
        $this->require($destinations->count() <= $planningDays, 'Allow at least one planning day per destination.');
        $destinations = $destinations->mapWithKeys(fn ($destination) => ['region-'.$destination->id => [
            'label' => $destination->name, 'latitude' => $destination->latitude, 'longitude' => $destination->longitude,
        ]])->all();

        $points = ['start' => $this->point($trip->start_location_text ?: 'Trip start', $trip->start_latitude, $trip->start_longitude)];
        $endpoint = $trip->route_type === 'return_to_start' ? 'start' : null;
        if ($endpoint === null && $trip->end_latitude !== null && $trip->end_longitude !== null) {
            $endpoint = 'finish';
            $points[$endpoint] = $this->point($trip->end_location_text ?: 'Trip end', $trip->end_latitude, $trip->end_longitude);
        }
        $choices = $trip->attractions->sortBy('id');
        $includeAttractionIds = array_values(array_unique(array_map('intval', $includeAttractionIds)));
        $this->require(count($includeAttractionIds) <= 60 && count($choices) + count(array_diff($includeAttractionIds, $choices->modelKeys())) <= 60,
            'The editor supports at most 60 attractions.');
        $additional = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])
            ->whereIn('id', $includeAttractionIds)
            ->where('is_active', true)
            ->where('is_stale', false)
            ->whereNull('merged_into_attraction_id')
            ->get();
        $this->require($additional->count() === count($includeAttractionIds), 'An added attraction is no longer available.');
        $choices = $choices->concat($additional->whereNotIn('id', $choices->modelKeys()))->unique('id')->sortBy('id');
        $budget = $this->factory->partyCost($trip->budget_amount, $trip->budget_currency, $trip->budget_currency, 1);
        $this->require($budget <= 100_000_000, 'Generation supports budgets up to 1,000,000 in the selected currency.');
        $attractions = [];
        foreach ($choices as $place) {
            $key = 'place-'.$place->id;
            $attractions[$key] = $this->attraction($place, $trip, $destinations, $from, $end->modify('+2 days'));
            if (! $attractions[$key]['issues']) {
                $points[$key] = $this->point($place->name, $place->latitude, $place->longitude, $attractions[$key]['destination']);
            }
        }
        $interests = $trip->interests->filter(fn ($tag) => $tag->is_active && $tag->pivot->importance_weight !== null)
            ->mapWithKeys(fn ($tag) => ['tag-'.$tag->id => (float) $tag->pivot->importance_weight])->sortKeys()->all();
        $catalogSummary = [];
        $automatic = [];
        // Bound the catalog pool fairly across destinations before ranking. Explicit choices are never silently removed.
        $quota = max(1, intdiv(max(0, 60 - count($attractions)), count($destinations)));
        foreach (array_keys($destinations) as $destination) {
            $pool = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])
                ->where('destination_id', substr($destination, 7))
                ->where('is_active', true)
                ->where('is_stale', false)
                ->whereNull('merged_into_attraction_id')
                ->whereIn('readiness_status', ['verified', 'published'])
                ->whereNotIn('id', $choices->modelKeys())->orderByDesc('quality_score')->orderBy('id')->limit($quota)->get();
            $catalogSummary[$destination] = ['inspected' => $pool->count(), 'ready' => 0, 'missing' => []];
            foreach ($pool as $place) {
                $candidate = $this->attraction($place, $trip, $destinations, $from, $end->modify('+2 days'));
                if ($candidate['issues']) {
                    $catalogSummary[$destination]['missing'] = array_values(array_unique(array_merge($catalogSummary[$destination]['missing'], $candidate['issues'])));
                } else {
                    $automatic['place-'.$place->id] = $candidate;
                    $catalogSummary[$destination]['ready']++;
                }
            }
        }
        $max = (int) config('geographic.max_matrix_points');
        $slots = max(0, $max - count($points) - min(count($days) - 1, count($destinations)));
        $ranking = app(ItineraryGenerator::class)->rankCandidates($automatic, ['interests' => $interests, 'budget_minor' => $budget, 'environment' => $preference]);
        $ranked = array_column($ranking['ranked'] ?? [], 'id');
        $chosen = [];
        // Preserve an opportunity to visit every destination, then fill remaining matrix capacity by score.
        foreach (array_keys($destinations) as $destination) {
            if (collect($attractions)->contains(fn ($place) => ! $place['issues'] && $place['destination'] === $destination)) {
                continue;
            }
            foreach ($ranked as $id) {
                if ($automatic[$id]['destination'] === $destination) {
                    $chosen[] = $id;
                    break;
                }
            }
        }
        $chosen = array_slice(array_values(array_unique(array_merge($chosen, $ranked))), 0, $slots);
        foreach ($chosen as $id) {
            $attractions[$id] = $automatic[$id];
            $place = $automatic[$id];
            // Coordinates are captured with each automatic candidate, never inferred from the destination.
            $points[$id] = $place['point'];
        }
        // The generator adds at most one overnight routing point per destination.
        $max = (int) config('geographic.max_matrix_points');
        $this->require(count($points) + min(count($days) - 1, count($destinations)) <= $max,
            "The road matrix supports {$max} locations including trip endpoints and overnight bases. Select fewer attractions or split the trip.");

        return [
            'revision' => $trip->input_revision, 'timezone' => $trip->timezone,
            'trip_type' => $trip->trip_type, 'days' => $days, 'destinations' => $destinations,
            'currency' => $trip->budget_currency, 'budget_minor' => $budget, 'budget_flexibility' => $trip->budget_flexibility,
            'travelers' => (int) $trip->traveler_count, 'pace' => $trip->travel_pace, 'environment' => $preference,
            'endpoint' => $endpoint, 'points' => $points, 'attractions' => $attractions, 'interests' => $interests,
            'catalog_summary' => $catalogSummary,
            'mode' => ['id' => $mode->id, 'code' => $mode->mode_code, 'label' => $mode->name, 'profile' => $mode->routing_profile,
                'estimated_speed_kph' => $mode->estimated_speed_kph, 'distance_factor' => $mode->distance_factor],
            'bus_category' => 'normal',
            'official_bus_fares' => $officialFares->map(fn ($fare) => [
                'id' => $fare->id, 'origin_key' => $fare->origin_key, 'destination_key' => $fare->destination_key,
                'route_details' => $fare->route_details, 'distance_km' => $fare->distance_km,
                'normal_fare' => $fare->normal_fare, 'deluxe_fare' => $fare->deluxe_fare,
                'super_deluxe_fare' => $fare->super_deluxe_fare, 'currency' => $fare->currency,
                'validity_status' => $fare->validity_status, 'is_active' => $fare->is_active,
                'effective_from' => $fare->effective_from?->toDateString(),
                'effective_to' => $fare->effective_to?->toDateString(), 'source_url' => $fare->source_url,
                'source_notice_url' => $fare->source_notice_url,
            ])->all(),
            'rates' => $rates->map(fn ($rate) => [
                'id' => $rate->id, 'destination' => $rate->destination_id === null ? null : 'region-'.$rate->destination_id,
                'method' => $rate->rate_method, 'basis' => $rate->fare_basis, 'currency' => $rate->currency,
                'base' => $rate->base_fare, 'per_km' => $rate->rate_per_km, 'minimum' => $rate->minimum_fare,
                'fuel_price' => $rate->fuel_price_per_liter, 'fuel_consumption' => $rate->fuel_liters_per_100km,
                'capacity' => $rate->capacity_per_vehicle, 'cost_kind' => $rate->cost_kind, 'is_estimate' => $rate->is_estimate,
                'from' => $rate->effective_from?->toDateString(), 'to' => $rate->effective_to?->toDateString(),
                'source' => $rate->source_notes, 'verified' => $rate->verified_at->toDateString(),
            ])->all(),
        ];
    }

    private function attraction(Attraction $place, Trip $trip, array $destinations, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $priority = $place->pivot?->preference_type ?? 'preferred';
        $destination = 'region-'.$place->destination_id;
        $issues = match (true) {
            $priority === 'excluded' => ['Excluded in the trip settings.'],
            $place->pivot !== null && ! $place->pivot->is_selected => ['Saved as a preference only.'],
            ! isset($destinations[$destination]) => ['The attraction is outside the selected trip destinations.'],
            default => array_column($this->readiness->check($place)['missing'], 'message'),
        };
        if (! $issues && (int) $place->estimated_visit_minutes > 2880) {
            $issues[] = 'The reviewed visit duration exceeds the scheduler limit of 48 hours.';
        }
        if (! $issues && $place->tags->filter->is_active->count() > 256) {
            $issues[] = 'The number of reviewed interest associations exceeds the scorer limit.';
        }
        $cost = null;
        if (! $issues) {
            $cost = $this->factory->partyCost($place->entrance_fee, $place->fee_currency, $trip->budget_currency,
                $place->fee_basis === 'per_person' ? $trip->traveler_count : 1);
            if ($cost === null) {
                $issues[] = 'The reviewed admission fee is in a different currency.';
            }
        }

        return [
            'id' => $place->id, 'label' => $place->name, 'destination' => $destination, 'priority' => $priority,
            'stop_order' => $place->pivot?->stop_order, 'issues' => $issues,
            'point' => $issues ? null : $this->point($place->name, $place->latitude, $place->longitude, $destination),
            'cost_minor' => $cost, 'fee' => $place->entrance_fee, 'fee_basis' => $place->fee_basis,
            'fee_currency' => $place->fee_currency, 'fee_source' => $place->fee_source_notes,
            'hours' => $issues ? null : $this->factory->openingHours($place, $from, $until),
            'seconds' => (int) $place->estimated_visit_minutes * 60,
            'environment' => $place->indoor_outdoor, 'quality' => $place->quality_score,
            'interests' => $issues ? [] : $place->tags->filter->is_active->sortBy('id')
                ->mapWithKeys(fn ($tag) => ['tag-'.$tag->id => (float) $tag->pivot->weight])->all(),
            'evidence' => [
                'source' => $place->source_name, 'source_url' => $place->source_url,
                'verified' => $place->last_verified_at?->toDateString(), 'coordinates' => $place->coordinate_notes,
                'coordinate_source' => $place->coordinate_source, 'coordinates_verified' => $place->coordinates_verified_at?->toDateString(),
                'hours' => $place->hours_source_notes, 'hours_verified' => $place->hours_verified_at?->toDateString(),
                'duration' => $place->duration_source_notes, 'accessibility' => $place->accessibility_notes,
            ],
        ];
    }

    private function point(string $label, string $latitude, string $longitude, ?string $destination = null): array
    {
        return compact('label', 'latitude', 'longitude', 'destination');
    }

    private function require(bool $satisfied, string $message): void
    {
        if (! $satisfied) {
            throw ValidationException::withMessages(['generation' => $message]);
        }
    }
}
