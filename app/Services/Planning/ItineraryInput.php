<?php

namespace App\Services\Planning;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Models\TransportRouteFare;
use App\Models\Trip;
use App\Services\TravelHistory;
use App\Support\Duration;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ItineraryInput
{
    /**
     * Visits the traveller took out by hand that should stay out of a new plan. Saving the place afterwards, or making it
     * a must-visit, is a new wish and ends that.
     *
     * @param  list<string>  $removed
     * @return list<string>
     */
    public static function stillRemoved(array $removed, array $before, array $now): array
    {
        $chosen = fn (array $input, string $id) => ($input['attractions'][$id]['chosen'] ?? false) && $input['attractions'][$id]['priority'] !== 'excluded';

        return array_values(array_filter($removed, fn ($id) => ($now['attractions'][$id]['priority'] ?? null) !== 'must_visit'
            && ($chosen($before, $id) || ! $chosen($now, $id))));
    }

    /** Selected village destinations ('region-{id}' => true) for the trip being captured. */
    private array $villages = [];

    public function __construct(private PlanningSnapshotFactory $factory, private PlanningReadinessService $readiness, private TrekPlanner $treks,
        private AttractionRanker $ranker, private PackageItineraryEvidence $packages, private TravelHistory $history,
        private TransferHubs $hubs, private DestinationSurroundings $surroundings, private LocationResolver $locations) {}

    public function capture(Trip $trip, array $includeAttractionIds = []): array
    {
        if ($trip->isTrekking()) {
            $this->require($includeAttractionIds === [], 'Trek plans follow their route stages and cannot be edited visit by visit.');

            return $this->treks->capture($trip);
        }
        $this->villages = [];
        [$trip, $overrides, $preference, $rates, $officialFares] = DB::transaction(function () use ($trip) {
            $trip = $trip->fresh(['destinations.parent', 'primaryDestination.parent', 'interests', 'transportModes',
                'attractions.destination', 'attractions.category', 'attractions.tags',
                'attractions.weeklyHours', 'attractions.dateExceptions']);
            abort_unless($trip !== null, 409, 'The trip changed. Reload it before generating.');
            $destinations = $trip->destinations->modelKeys() ?: array_filter([$trip->destination_id]);
            $selectedMode = $this->mode($trip);
            $primaryModeId = $selectedMode?->id;
            $rates = TransportRate::query()->where('transport_mode_id', $primaryModeId)
                ->where('is_active', true)->whereNotNull('verified_at')
                ->where(fn ($query) => $query->whereNull('destination_id')->orWhereIn('destination_id', $destinations))
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<', $trip->end_date->addDay()->toDateString()))
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $trip->start_date->toDateString()))
                ->orderBy('id')->limit(257)->get();
            // Buses and shared jeeps have route fares.
            $bus = in_array($selectedMode?->mode_code, ['public-bus', 'sumo-jeep'], true) ? $selectedMode : null;
            $names = $trip->destinations->isNotEmpty() ? $trip->destinations->pluck('name') : collect([$trip->primaryDestination?->name])->filter();
            // The start and finish towns count too: most journeys begin outside the chosen destinations.
            $keys = $names->concat(explode(',', $trip->start_location_text.','.$trip->end_location_text))
                ->map(fn ($name) => DotmFareImporter::key(trim((string) $name)))->filter()->unique()->values()->all();
            $officialFares = $bus === null ? collect() : TransportRouteFare::where('transport_mode_id', $bus->id)
                ->where('is_active', true)->whereIn('origin_key', $keys)->whereIn('destination_key', $keys)
                ->where(fn ($query) => $query->where('validity_status', 'pending')
                    ->orWhere(fn ($query) => $query->where('validity_status', 'confirmed')
                        ->where('effective_from', '<=', $trip->end_date->toDateString())
                        ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $trip->start_date->toDateString()))))
                ->orderBy('id')->limit(257)->get();

            return [
                $trip,
                DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->get()->keyBy('date'),
                DB::table('trip_preferences')->where('trip_id', $trip->id)->value('indoor_outdoor_preference'),
                $rates,
                $officialFares,
            ];
        });

        $notes = [];
        $mode = $this->mode($trip);
        if ($mode !== null && ! $trip->transportModes->contains('id', $mode->id)) {
            $notes[] = "No transport was chosen, so the plan uses {$mode->name}. Change it in trip settings.";
        }
        $hasBudget = $trip->budget_amount !== null;
        if (! $hasBudget) {
            $notes[] = 'No budget was entered, so costs were estimated but did not limit the plan.';
        }
        $trip->budget_currency ??= 'NPR';
        $start = $this->startPoint($trip);
        if ($start !== null && ($trip->start_latitude === null || $trip->start_longitude === null)) {
            $notes[] = "The starting point \"{$trip->start_location_text}\" has no exact position, so times start from the centre of {$start['label']}. Select an address in trip settings for better times.";
        }
        $this->require((bool) $mode?->isSupported(), 'Choose a supported transport mode for itinerary planning.');
        $this->require(in_array($trip->trip_type, ['city', 'intercity'], true), 'Choose a city or intercity road trip to generate an itinerary.');
        $this->require(array_key_exists($trip->budget_currency ?? '', config('travel.currencies')), 'Choose a supported budget currency.');
        $this->require($start !== null, 'Search for your starting location in trip settings and select a result.');
        $this->require($trip->route_type === 'return_to_start' || $trip->end_latitude !== null || blank($trip->end_location_text),
            'Set coordinates for the named end location or clear it to leave the route open.');
        $this->require($trip->timezone && in_array($trip->timezone, timezone_identifiers_list(), true), 'Choose a supported trip timezone.');
        $this->require($trip->start_date->diffInDays($trip->end_date) < (int) config('planner.max_days'), 'Generation supports up to '.config('planner.max_days').' calendar days.');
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
        $this->villages = $destinations->filter(fn ($destination) => $destination->destination_type === 'village')
            ->mapWithKeys(fn ($destination) => ['region-'.$destination->id => true])->all();
        $hubs = $this->hubs->for($destinations);
        $destinations = $destinations->mapWithKeys(fn ($destination) => ['region-'.$destination->id => [
            'label' => $destination->name, 'latitude' => $destination->latitude, 'longitude' => $destination->longitude,
        ]])->all();

        $points = ['start' => $this->point($trip->start_location_text ?: 'Trip start', $start['latitude'], $start['longitude'])];
        $endpoint = $trip->route_type === 'return_to_start' ? 'start' : null;
        if ($endpoint === null && $trip->end_latitude !== null && $trip->end_longitude !== null) {
            $endpoint = 'finish';
            $points[$endpoint] = $this->point($trip->end_location_text ?: 'Trip end', $trip->end_latitude, $trip->end_longitude);
        }
        $choices = $trip->attractions->sortBy('id');
        $includeAttractionIds = array_values(array_unique(array_map('intval', $includeAttractionIds)));
        $most = (int) config('planner.max_candidates');
        $this->require(count($choices) + count(array_diff($includeAttractionIds, $choices->modelKeys())) <= $most,
            "A trip supports at most {$most} attractions.");
        $additional = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])
            ->whereIn('id', $includeAttractionIds)
            ->where('is_active', true)
            ->where('is_stale', false)
            ->whereNull('merged_into_attraction_id')
            ->get();
        $this->require($additional->count() === count($includeAttractionIds), 'An added attraction is no longer available.');
        $choices = $choices->concat($additional->whereNotIn('id', $choices->modelKeys()))->unique('id')->sortBy('id');
        $budget = $hasBudget ? $this->factory->partyCost($trip->budget_amount, $trip->budget_currency, $trip->budget_currency, 1) : 100_000_000;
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
        $interestLabels = $trip->interests->mapWithKeys(fn ($tag) => ['tag-'.$tag->id => $tag->name])->only(array_keys($interests))->all();
        $catalogSummary = [];
        $automatic = [];
        // Bound the catalog pool fairly across destinations before ranking. Explicit choices are never silently removed.
        $quota = min((int) config('planner.candidates_per_destination'),
            max(1, intdiv(max(0, $most - count($attractions)), count($destinations))));
        foreach (array_keys($destinations) as $destination) {
            $pool = $this->catalog($destination, $destinations[$destination], isset($this->villages[$destination]))
                ->with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])
                ->whereNotIn('id', $choices->modelKeys())
                // Reviewed attractions always fill the pool before provisional ones.
                ->orderByRaw("CASE WHEN readiness_status IN ('verified', 'published') THEN 0 ELSE 1 END")
                ->orderByDesc('quality_score')->orderBy('id')->limit($quota)->get();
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
        // Hints only: what the traveller has liked before, and which places published itineraries often include.
        $history = array_intersect_key($this->history->for($trip->user, $trip->id), ['visited' => true, 'interests' => true]);
        $evidence = $this->packages->forTrip($destinations, count($days),
            array_column([...array_values($attractions), ...array_values($automatic)], 'id'), $trip->attractions->modelKeys());
        $ranking = $this->ranker->rank($automatic, ['interests' => $interests, 'budget_minor' => $budget, 'environment' => $preference,
            'history' => $history, 'package_evidence' => $evidence]);
        // Offer each destination about as many places as its days can hold (plus a small reserve for
        // repairs). Sending far more lets the day grouping drop well-ranked places purely by geography.
        $perDay = (int) (config('planner.pace_max_visits')[$trip->travel_pace] ?? config('planner.pace_max_visits.balanced'));
        $regions = array_keys($destinations);
        $usable = array_count_values(array_column(array_filter([...$attractions, ...$automatic], fn ($place) => ! $place['issues']), 'destination'));
        $destinationDays = TripSkeleton::allocate($planningDays, array_replace(array_fill_keys($regions, 0), array_intersect_key($usable, $destinations)));
        $capacity = array_map(fn ($count) => $count * $perDay, $destinationDays);
        foreach ($attractions as $place) {
            if (! $place['issues'] && isset($capacity[$place['destination']])) {
                $capacity[$place['destination']]--;
            }
        }
        $taken = [];
        foreach (array_column($ranking['ranked'], 'id') as $id) {
            $region = $automatic[$id]['destination'];
            if (($taken[$region] ?? 0) < (int) ceil(max(0, $capacity[$region] ?? 0) * 1.2) + 2) {
                $taken[$region] = ($taken[$region] ?? 0) + 1;
                $attractions[$id] = $automatic[$id];
                // Coordinates are captured with each automatic candidate, never inferred from the destination.
                $points[$id] = $automatic[$id]['point'];
            }
        }

        $surroundings = $this->surroundings->for($destinations, $attractions, array_values($interestLabels), $planningDays);

        return [
            'hubs' => $hubs, 'surroundings' => $surroundings, 'notes' => $notes, 'budget_provided' => $hasBudget,
            'revision' => $trip->input_revision, 'timezone' => $trip->timezone,
            'trip_type' => $trip->trip_type, 'days' => $days, 'destinations' => $destinations,
            'currency' => $trip->budget_currency, 'budget_minor' => $budget, 'budget_flexibility' => $trip->budget_flexibility,
            'travelers' => (int) $trip->traveler_count, 'pace' => $trip->travel_pace, 'environment' => $preference,
            'endpoint' => $endpoint, 'points' => $points, 'attractions' => $attractions, 'interests' => $interests,
            'destination_days' => $destinationDays, 'catalog_summary' => $catalogSummary, 'interest_labels' => $interestLabels, 'history' => $history, 'package_evidence' => $evidence,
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

    /** The transport to plan with: the main choice, another usable choice, or a sensible default. */
    public function mode(Trip $trip): ?TransportMode
    {
        $chosen = $trip->transportModes->firstWhere('id', $trip->primary_transport_mode_id);
        if ($chosen !== null) {
            return $chosen;
        }
        if ($trip->transportModes->isNotEmpty()) {
            return $trip->transportModes->sortBy('id')->first(fn ($mode) => $mode->isSupported()) ?? $trip->transportModes->first();
        }
        $modes = TransportMode::whereIn('mode_code', config('planner.default_modes'))->get()->filter->isSupported()->keyBy('mode_code');

        return collect(config('planner.default_modes'))->map(fn ($code) => $modes->get($code))->filter()->first();
    }

    /** Where the trip starts: the selected position, or the centre of a place the typed name clearly means. */
    public function startPoint(Trip $trip): ?array
    {
        return $trip->start_latitude !== null && $trip->start_longitude !== null
            ? ['label' => $trip->start_location_text ?: 'Trip start', 'latitude' => (string) $trip->start_latitude, 'longitude' => (string) $trip->start_longitude]
            : $this->locations->resolve($trip->start_location_text);
    }

    /** @return list<string> names of the trip destinations that have no catalog place to plan with */
    public function destinationsWithoutPlaces(Trip $trip): array
    {
        $destinations = $trip->destinations->isNotEmpty() ? $trip->destinations : collect([$trip->primaryDestination])->filter();

        return $destinations->filter(fn ($destination) => $this->catalog('region-'.$destination->id,
            ['latitude' => $destination->latitude, 'longitude' => $destination->longitude], $destination->destination_type === 'village')->doesntExist())
            ->pluck('name')->values()->all();
    }

    /** Places the planner may use for one destination. */
    private function catalog(string $key, array $destination, bool $village): Builder
    {
        return Attraction::query()
            // Catalog attractions are linked to cities and towns; a village draws on everything around it.
            ->when($village,
                fn ($query) => $this->withinRadius($query, $destination),
                // A town also covers remote attractions catalogued under the villages around it.
                fn ($query) => $query->whereIn('destination_id', Destination::where('parent_id', substr($key, 7))
                    ->where('destination_type', 'village')->pluck('id')->push((int) substr($key, 7))))
            ->where('is_active', true)
            ->where('is_stale', false)
            ->whereNull('merged_into_attraction_id')
            ->whereIn('readiness_status', $this->provisionalEnabled()
                ? array_merge(['verified', 'published'], $this->provisionalStates())
                : ['verified', 'published']);
    }

    private function attraction(Attraction $place, Trip $trip, array $destinations, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $priority = $place->pivot?->preference_type ?? 'preferred';
        $destination = $this->region($place, $destinations);
        $missing = [];
        $issues = match (true) {
            $priority === 'excluded' => ['Excluded in the trip settings.'],
            $place->pivot !== null && ! $place->pivot->is_selected => ['Saved as a preference only.'],
            ! isset($destinations[$destination]) => ['The attraction is outside the selected trip destinations.'],
            default => array_column($missing = $this->readiness->check($place)['missing'], 'message'),
        };
        if ($issues && $missing && $this->canUseProvisionally($place, $missing)) {
            return $this->provisionalAttraction($place, $trip, $destination, $priority, $from, $until, $missing);
        }
        if (! $issues && (int) $place->estimated_visit_minutes > 2880) {
            $issues[] = 'The reviewed visit duration exceeds the scheduler limit of 48 hours.';
        }
        if (! $issues && $place->tags->filter->is_active->count() > 256) {
            $issues[] = 'The number of reviewed interest associations exceeds the scorer limit.';
        }
        $cost = null;
        $fee = $place->feeFor($trip->user?->nationality);
        if (! $issues) {
            $cost = $this->factory->partyCost($fee, $place->fee_currency, $trip->budget_currency,
                $place->fee_basis === 'per_person' ? $trip->traveler_count : 1);
            if ($cost === null) {
                $issues[] = 'The reviewed admission fee is in a different currency.';
            }
        }

        return [
            'id' => $place->id, 'label' => $place->name, 'destination' => $destination, 'priority' => $priority,
            'chosen' => $place->pivot !== null, 'stop_order' => $place->pivot?->stop_order, 'issues' => $issues,
            'provisional' => false, 'warnings' => $issues ? [] : $this->feeWarnings($place, $trip),
            'point' => $issues ? null : $this->point($place->name, $place->latitude, $place->longitude, $destination),
            'cost_minor' => $cost, 'fee' => $fee, 'fee_basis' => $place->fee_basis,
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

    /**
     * The trip destination an attraction belongs to: its own destination when selected, otherwise a
     * selected village within the village radius (attractions are catalogued under nearby towns).
     */
    private function region(Attraction $place, array $destinations): string
    {
        $own = 'region-'.$place->destination_id;
        if (isset($destinations[$own])) {
            return $own;
        }
        $parent = $place->destination?->destination_type === 'village' ? 'region-'.$place->destination->parent_id : null;
        if ($parent !== null && isset($destinations[$parent]) && ! isset($this->villages[$parent])) {
            return $parent;
        }
        if (! $this->villages) {
            return $own;
        }
        $best = null;
        $bestKm = $this->villageRadiusKm();
        foreach (array_keys($this->villages) as $key) {
            $km = $this->km((float) $destinations[$key]['latitude'], (float) $destinations[$key]['longitude'], (float) $place->latitude, (float) $place->longitude);
            if ($km <= $bestKm) {
                [$best, $bestKm] = [$key, $km];
            }
        }

        return $best ?? $own;
    }

    private function withinRadius($query, array $destination)
    {
        $lat = (float) $destination['latitude'];
        $lng = (float) $destination['longitude'];
        $radius = $this->villageRadiusKm();
        $dLat = $radius / 111.0;
        $dLng = $radius / (111.0 * max(0.1, cos(deg2rad($lat))));
        // Bounding box first (indexed), then the exact circle.
        $ids = Attraction::query()->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
            ->get(['id', 'latitude', 'longitude'])
            ->filter(fn ($a) => $this->km($lat, $lng, (float) $a->latitude, (float) $a->longitude) <= $radius)
            ->modelKeys();

        return $query->whereIn('id', $ids);
    }

    private function villageRadiusKm(): float
    {
        return (float) config('travel.village_attraction_radius_km', 15);
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function provisionalEnabled(): bool
    {
        return (bool) config('travel.provisional_attractions.enabled', false);
    }

    private function provisionalStates(): array
    {
        return array_values(array_diff((array) config('travel.provisional_attractions.readiness_states', []), ['verified', 'published']));
    }

    /**
     * An unreviewed attraction may be scheduled with stated assumptions only when its identity and
     * location are trustworthy: active, in an active trip destination, inside Nepal, with coordinates,
     * and not stale, merged, rejected or archived.
     */
    private function canUseProvisionally(Attraction $place, array $missing): bool
    {
        if (! $this->provisionalEnabled()) {
            return false;
        }
        $codes = array_column($missing, 'code');
        $readinessOk = in_array($place->readiness_status, ['verified', 'published'], true)
            || in_array($place->readiness_status, $this->provisionalStates(), true);

        return ! array_intersect($codes, ['destination', 'nepal_boundary'])
            && $readinessOk
            && ! $place->is_stale
            && $place->merged_into_attraction_id === null
            && is_numeric($place->latitude) && is_numeric($place->longitude)
            && ((int) $place->estimated_visit_minutes) <= 2880
            && $place->tags->filter->is_active->count() <= 256;
    }

    private function provisionalAttraction(Attraction $place, Trip $trip, string $destination, string $priority,
        DateTimeImmutable $from, DateTimeImmutable $until, array $missing): array
    {
        $codes = array_column($missing, 'code');
        $warnings = [in_array('review', $codes, true)
            ? 'Provisional: this attraction has not been reviewed by an administrator.'
            : 'Provisional: some visit details for this attraction are estimates.'];

        $minutes = (int) $place->estimated_visit_minutes;
        if ($minutes <= 0) {
            $minutes = $this->defaultVisitMinutes($place);
            $warnings[] = 'Visit length of '.Duration::text($minutes).' is a typical estimate for this kind of place.';
        }

        $cost = null;
        $fee = $place->feeFor($trip->user?->nationality);
        if ($fee !== null && (float) $fee >= 0) {
            $cost = $this->factory->partyCost($fee, $place->fee_currency, $trip->budget_currency,
                $place->fee_basis === 'per_group' ? 1 : $trip->traveler_count);
        }
        $feeKnown = $cost !== null;
        if (! $feeKnown) {
            $cost = 0;
            $warnings[] = 'Entry fee is unknown and is not included in the budget.';
        } elseif (array_intersect($codes, ['fee', 'fee_basis'])) {
            $warnings[] = 'Entry fee has not been verified.';
        }

        $warnings = [...$warnings, ...$this->feeWarnings($place, $trip)];

        $hours = in_array('hours', $codes, true) ? null : $this->factory->openingHours($place, $from, $until);
        if ($hours === null) {
            $hours = $this->assumedHours($from, $until);
            $assumed = config('travel.provisional_attractions.assumed_hours');
            $warnings[] = "Opening hours are unknown; assumed {$assumed['opens']}–{$assumed['closes']}. Check before visiting.";
        }

        $interests = $place->tags->filter(fn ($tag) => $tag->is_active && $tag->pivot->weight !== null
            && (float) $tag->pivot->weight > 0 && (float) $tag->pivot->weight <= 1)
            ->sortBy('id')->mapWithKeys(fn ($tag) => ['tag-'.$tag->id => (float) $tag->pivot->weight])->all();
        $quality = $place->quality_score === null ? null
            : round((float) $place->quality_score * (float) config('travel.provisional_attractions.quality_factor', 0.6), 2);

        return [
            'id' => $place->id, 'label' => $place->name, 'destination' => $destination, 'priority' => $priority,
            'chosen' => $place->pivot !== null, 'stop_order' => $place->pivot?->stop_order, 'issues' => [],
            'provisional' => true, 'warnings' => $warnings,
            'point' => $this->point($place->name, $place->latitude, $place->longitude, $destination),
            'cost_minor' => $cost, 'fee' => $feeKnown ? $fee : null,
            'fee_basis' => $feeKnown ? ($place->fee_basis === 'per_group' ? 'per_group' : 'per_person') : 'per_group',
            'fee_currency' => $place->fee_currency,
            'fee_source' => $feeKnown && filled($place->fee_source_notes) ? $place->fee_source_notes
                : ($feeKnown ? 'Unverified catalog value' : 'Unknown entry fee (provisional attraction)'),
            'hours' => $hours,
            'seconds' => $minutes * 60,
            'environment' => $place->indoor_outdoor, 'quality' => $quality,
            'interests' => $interests,
            'evidence' => [
                'source' => $place->source_name, 'source_url' => $place->source_url,
                'verified' => null, 'coordinates' => $place->coordinate_notes,
                'coordinate_source' => $place->coordinate_source, 'coordinates_verified' => $place->coordinates_verified_at?->toDateString(),
                'hours' => $place->hours_source_notes, 'hours_verified' => $place->hours_verified_at?->toDateString(),
                'duration' => $place->duration_source_notes, 'accessibility' => $place->accessibility_notes,
                'provisional' => true, 'missing' => $codes,
            ],
        ];
    }

    /** Says so when a Nepali traveller is charged the standard ticket because no Nepali one is recorded. */
    private function feeWarnings(Attraction $place, Trip $trip): array
    {
        return $trip->user?->nationality === 'nepali' && $place->nepali_entrance_fee === null && (float) $place->entrance_fee > 0
            ? ['Nepali ticket price is not recorded, so the standard entry fee is used.'] : [];
    }

    private function defaultVisitMinutes(Attraction $place): int
    {
        $name = mb_strtolower((string) $place->category?->name.' '.$place->place_type.' '.$place->subcategory);
        foreach ((array) config('travel.provisional_attractions.visit_minutes_by_category', []) as $keyword => $minutes) {
            if ($keyword !== '' && str_contains($name, mb_strtolower($keyword))) {
                return max(1, min(2880, (int) $minutes));
            }
        }

        return max(1, min(2880, (int) config('travel.provisional_attractions.default_visit_minutes', 90)));
    }

    /**
     * Daily assumed opening window in the same structure as PlanningSnapshotFactory::openingHours().
     */
    private function assumedHours(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $assumed = config('travel.provisional_attractions.assumed_hours');
        $zone = new DateTimeZone(in_array($assumed['timezone'] ?? '', timezone_identifiers_list(), true) ? $assumed['timezone'] : 'Asia/Kathmandu');
        $date = new DateTimeImmutable($from->setTimezone($zone)->format('Y-m-d'), $zone);
        $last = (new DateTimeImmutable('@'.($until->getTimestamp() - 1)))->setTimezone($zone)->format('Y-m-d');
        $dates = [];
        while ($date->format('Y-m-d') <= $last) {
            $day = $date->format('Y-m-d');
            $opens = new DateTimeImmutable($day.' '.$assumed['opens'], $zone);
            $closes = new DateTimeImmutable($day.' '.$assumed['closes'], $zone);
            $dates[$day] = $closes > $opens ? [[$opens->getTimestamp(), $closes->getTimestamp()]] : [];
            $date = $date->modify('+1 day');
        }

        return ['timezone' => $zone->getName(), 'dates' => $dates];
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
