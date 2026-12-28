<?php

namespace App\Services\Recommendations;

use App\Algorithms\PreferenceScorer;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\PlaceMedia;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\TrekPlanner;
use App\Services\TravelPackages\LocalPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A small, varied set of trip ideas for one traveller: sightseeing destinations and trekking routes,
 * ranked with the planner's weighted PreferenceScorer.
 *
 * Signals: profile interests, indoor/outdoor preference, pace, preferred trek difficulty and currency;
 * history from the traveller's own trips (destinations, trek routes, durations, budgets, party size),
 * saved places and saved itineraries. Visited destinations are never excluded. When the traveller already
 * has a trip equivalent to an idea, the card opens that saved trip instead of proposing a new copy.
 * Costs are only what the catalog states: admission fees in the traveller's currency, and a trek's
 * published package price from an administrator-verified reference, in its own currency.
 */
final class TripRecommendationService
{
    public const LIMIT = 6;

    private const PER_KIND = 3;

    private const PER_DAY = ['relaxed' => 3, 'balanced' => 5, 'packed' => 8];

    private const OUTDOOR_TAG_WORDS = ['trek', 'hik', 'mountain', 'nature', 'adventure', 'outdoor', 'walk', 'himal'];

    public function __construct(private PreferenceScorer $scorer) {}

    /** @return list<array<string, mixed>> */
    public function forUser(User $user, int $limit = self::LIMIT): array
    {
        $profile = $this->profile($user);
        $candidates = $this->destinationCandidates($profile) + $this->trekCandidates($profile);
        if ($candidates === []) {
            return [];
        }
        $ranking = $this->scorer->rank(array_map(fn ($candidate) => [
            'interests' => $candidate['interests'], 'factors' => $candidate['factors'],
        ], array_slice($candidates, 0, 60, true)), $profile['interests']);
        $scores = [];
        foreach ($ranking['ranked'] ?? [] as $row) {
            // An idea the traveller already planned stays visible but makes room for new ones.
            $scores[$row['id']] = ($row['score'] ?? 0) * ($candidates[$row['id']]['existing'] ? 0.85 : 1.0);
        }
        arsort($scores);

        $taken = ['destination' => 0, 'trek' => 0];
        $cards = [];
        foreach (array_keys($scores) as $id) {
            $candidate = $candidates[$id];
            if ($taken[$candidate['kind']] >= self::PER_KIND) {
                continue;
            }
            $taken[$candidate['kind']]++;
            $cards[] = $this->card($candidate, $scores[$id], $ranking['ranked'], $profile);
            if (count($cards) >= $limit) {
                break;
            }
        }

        return $cards;
    }

    private function profile(User $user): array
    {
        $preferences = $user->preferences;
        $interests = $user->defaultInterests()->where('is_active', true)->get()
            ->filter(fn ($tag) => $tag->pivot->weight > 0)->mapWithKeys(fn ($tag) => ['tag-'.$tag->id => 1.0])->all();
        $trips = $user->trips()->whereNull('archived_at')->with(['destinations:id,name', 'trekkingRoute:id,name,linked_route_id'])->get();
        $versions = DB::table('itinerary_versions')->whereIn('trip_id', $trips->modelKeys())
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")->orderByDesc('id')
            ->get(['id', 'trip_id', 'status'])->groupBy('trip_id')->map->first();
        $durations = $trips->map(fn (Trip $trip) => (int) $trip->start_date->diffInDays($trip->end_date) + 1)->filter()->sort()->values();
        $saved = DB::table('saved_places')->join('attractions', 'attractions.id', '=', 'saved_places.attraction_id')
            ->leftJoin('destinations', 'destinations.id', '=', 'attractions.destination_id')
            ->where('saved_places.user_id', $user->id)
            ->selectRaw("CASE WHEN destinations.destination_type = 'village' AND destinations.parent_id IS NOT NULL THEN destinations.parent_id ELSE attractions.destination_id END AS destination_id, COUNT(*) AS saved")
            ->groupByRaw("CASE WHEN destinations.destination_type = 'village' AND destinations.parent_id IS NOT NULL THEN destinations.parent_id ELSE attractions.destination_id END")
            ->pluck('saved', 'destination_id')->map(fn ($count) => (int) $count)->all();

        $existing = [];
        foreach ($trips as $trip) {
            $destinationIds = $trip->destinations->modelKeys() ?: array_filter([$trip->destination_id]);
            $keys = $trip->isTrekking() && $trip->trekking_route_id
                ? ['trek-'.($trip->trekkingRoute?->linked_route_id ?? $trip->trekking_route_id)]
                : (count($destinationIds) === 1 ? ['destination-'.$destinationIds[0]] : []);
            foreach ($keys as $key) {
                $version = $versions->get($trip->id);
                // Prefer the trip that already has an itinerary.
                if (! isset($existing[$key]) || ($existing[$key]['version'] === null && $version !== null)) {
                    $existing[$key] = ['trip' => $trip, 'version' => $version];
                }
            }
        }
        $budgetPerDay = $trips->filter(fn ($trip) => $trip->budget_amount !== null && $trip->budget_currency === $user->preferred_currency)
            ->map(fn ($trip) => (float) $trip->budget_amount / max(1, $trip->start_date->diffInDays($trip->end_date) + 1))->median();

        return [
            'user' => $user,
            'nationality' => $user->nationality,
            'currency' => $user->preferred_currency ?: 'NPR',
            'interests' => $interests,
            'environment' => $preferences?->indoor_outdoor_preference,
            'pace' => $preferences?->default_travel_pace ?? 'balanced',
            'difficulty' => $preferences?->preferred_trek_difficulty,
            'typical_days' => $durations->isEmpty() ? null : (int) $durations->median(),
            'travellers' => (int) ($trips->sortByDesc('updated_at')->first()?->traveler_count ?? 1),
            'budget_per_day' => $budgetPerDay ? (float) $budgetPerDay : null,
            'trek_share' => $trips->isEmpty() ? null : $trips->filter->isTrekking()->count() / $trips->count(),
            'visited' => $trips->filter(fn ($trip) => $trip->end_date->isPast())
                ->flatMap(fn ($trip) => $trip->destinations->modelKeys() ?: array_filter([$trip->destination_id]))->unique()->all(),
            'saved' => $saved,
            'existing' => $existing,
        ];
    }

    private function destinationCandidates(array $profile): array
    {
        $destinations = Destination::where('is_active', true)->whereIn('destination_type', ['city', 'town'])
            ->withCount(['attractions' => fn ($query) => $query->where('is_active', true)->whereNull('merged_into_attraction_id')])
            ->orderBy('id')->get()->where('attractions_count', '>=', 2)->sortByDesc('attractions_count')->take(30)->values();
        if ($destinations->isEmpty()) {
            return [];
        }
        $places = Attraction::with(['tags' => fn ($query) => $query->where('is_active', true)])
            ->whereIn('destination_id', $destinations->modelKeys())->where('is_active', true)->where('is_stale', false)
            ->whereNull('merged_into_attraction_id')->orderByDesc('quality_score')->orderBy('id')
            ->get(['id', 'name', 'destination_id', 'quality_score', 'indoor_outdoor', 'entrance_fee', 'nepali_entrance_fee', 'fee_currency', 'fee_basis', 'estimated_visit_minutes'])
            ->groupBy('destination_id');
        $perDay = self::PER_DAY[$profile['pace']] ?? 5;
        $candidates = [];
        foreach ($destinations as $destination) {
            $pool = $places->get($destination->id, collect());
            if ($pool->count() < 2) {
                continue;
            }
            $days = $this->destinationDays($pool->count(), $perDay, $profile['typical_days']);
            $top = $pool->take($days * $perDay);
            $interests = [];
            foreach ($top as $place) {
                foreach ($place->tags as $tag) {
                    $interests['tag-'.$tag->id] = max($interests['tag-'.$tag->id] ?? 0, (float) $tag->pivot->weight);
                }
            }
            $qualities = $top->pluck('quality_score')->filter(fn ($value) => $value !== null);
            $outdoor = $top->whereIn('indoor_outdoor', ['outdoor', 'mixed'])->count() / max(1, $top->count());
            $priced = $top->filter(fn ($place) => $place->entrance_fee !== null && $place->fee_currency === $profile['currency']);
            $admissions = $priced->sum(fn ($place) => (float) $place->feeFor($profile['nationality']) * ($place->fee_basis === 'per_person' ? $profile['travellers'] : 1));
            $key = 'destination-'.$destination->id;
            $saved = $profile['saved'][$destination->id] ?? 0;
            $candidates[$key] = [
                'kind' => 'destination', 'model' => $destination, 'days' => $days, 'top' => $top, 'interests' => $interests,
                'existing' => $profile['existing'][$key] ?? null, 'saved' => $saved,
                'visited' => in_array($destination->id, $profile['visited'], true),
                'admissions' => $priced->isEmpty() ? null : round($admissions, 2), 'priced' => $priced->count(),
                'factors' => array_filter([
                    'priority' => min(1.0, 0.4 + 0.2 * $saved + ($profile['trek_share'] === null ? 0.1 : 0.3 * (1 - $profile['trek_share']))),
                    'quality' => $qualities->isEmpty() ? null : min(1.0, max(0.0, (float) $qualities->avg() / 100)),
                    'budget' => $this->budgetFit($priced->isEmpty() ? null : $admissions, $profile['budget_per_day'], $days),
                    'convenience' => $this->durationFit($days, $profile['typical_days']),
                    'pace' => min(1.0, $pool->count() / max(1, $days * $perDay)),
                    'environment' => match ($profile['environment']) {
                        'outdoor' => $outdoor, 'indoor' => 1 - $outdoor, default => null,
                    },
                ], fn ($value) => $value !== null),
            ];
        }

        return $candidates;
    }

    private function trekCandidates(array $profile): array
    {
        $routes = TrekkingRoute::where('is_active', true)->with('stages:id,trekking_route_id,day_number')
            ->orderBy('id')->limit(30)->get();
        if ($routes->isEmpty()) {
            return [];
        }
        $packages = TrekkingRoute::where('source_type', 'web_reference')->where('readiness_status', 'verified')
            ->get()->keyBy(fn ($package) => $package->linked_route_id ?? $package->id)
            ->union(TravelPackage::visible()->whereIn('linked_route_id', $routes->modelKeys())->orderByDesc('id')->get()->keyBy('linked_route_id'));
        $outdoorTags = DB::table('interest_tags')->where('is_active', true)
            ->where(function ($query) {
                foreach (self::OUTDOOR_TAG_WORDS as $word) {
                    $query->orWhere('slug', 'like', '%'.$word.'%')->orWhere('name', 'like', '%'.$word.'%');
                }
            })->pluck('id')->mapWithKeys(fn ($id) => ['tag-'.$id => 1.0])->all();
        $candidates = [];
        foreach ($routes as $route) {
            $group = $route->linked_route_id ?? $route->id;
            $key = 'trek-'.$group;
            // One idea per route: a published reference package and its curated route are the same trek.
            if (isset($candidates[$key]) && $route->isWebReference()) {
                continue;
            }
            $days = $route->dayCount() + (! $route->isHike() && ($route->max_altitude_m ?? 0) >= 3000 ? 1 : 0);
            $package = $route->isWebReference() ? ($route->isVerified() ? $route : null) : $packages->get($route->id);
            $candidates[$key] = [
                'kind' => 'trek', 'model' => $route, 'days' => $days, 'package' => $package, 'interests' => $outdoorTags,
                'existing' => $profile['existing'][$key] ?? $profile['existing']['trek-'.$route->id] ?? null,
                'factors' => array_filter([
                    'priority' => $profile['trek_share'] === null ? 0.5 : min(1.0, 0.3 + 0.7 * $profile['trek_share']),
                    'budget' => null,
                    'convenience' => $this->durationFit($days, $profile['typical_days']),
                    'pace' => $this->difficultyFit($route->difficulty, $profile['difficulty']),
                    'environment' => match ($profile['environment']) {
                        'outdoor' => 1.0, 'indoor' => 0.0, default => null,
                    },
                ], fn ($value) => $value !== null),
            ];
        }

        return $candidates;
    }

    private function card(array $candidate, float $score, array $ranked, array $profile): array
    {
        $model = $candidate['model'];
        $row = collect($ranked)->firstWhere('id', $candidate['kind'].'-'.($candidate['kind'] === 'trek' ? ($model->linked_route_id ?? $model->id) : $model->id));
        $reasons = [];
        $tagNames = DB::table('interest_tags')->whereIn('id', array_map(fn ($key) => (int) substr($key, 4), array_keys($row['matched_interests'] ?? [])))->pluck('name');
        if ($tagNames->isNotEmpty()) {
            $reasons[] = 'Matches your interest in '.$tagNames->take(3)->implode(', ');
        }
        $existing = $candidate['existing'];
        if ($candidate['kind'] === 'destination') {
            if ($candidate['saved'] > 0) {
                $reasons[] = 'You saved '.$candidate['saved'].' '.($candidate['saved'] === 1 ? 'place' : 'places').' here';
            }
            if ($candidate['visited']) {
                $reasons[] = 'You have been here before; the catalog has places you can add this time';
            }
            if ($profile['environment'] && $profile['environment'] !== 'mixed' && ($candidate['factors']['environment'] ?? 0) >= 0.6) {
                $reasons[] = 'Mostly '.$profile['environment'].' places, as your profile prefers';
            }
            $reasons[] = $candidate['top']->count().' catalog places fit about '.$candidate['days'].' '.($candidate['days'] === 1 ? 'day' : 'days').' at your '.$profile['pace'].' pace';
            $budget = $candidate['admissions'] === null
                ? 'Admission fees not recorded; transport, lodging and meals extra'
                : $profile['currency'].' '.number_format($candidate['admissions'], 0).' in recorded admission fees for '.$profile['travellers'].' '.($profile['travellers'] === 1 ? 'traveller' : 'travellers').' (transport, lodging and meals extra)';
            $description = $model->description ?? 'Highlights: '.$candidate['top']->take(3)->pluck('name')->implode(', ').'.';
            $action = $existing === null
                ? ['label' => 'View itinerary', 'method' => 'post', 'url' => route('traveler.recommendations.plan'),
                    'fields' => ['destination_id' => $model->id, 'days' => $candidate['days']]]
                : $this->existingAction($existing);

            $price = $candidate['admissions'] === null
                ? ['lead' => 'Admission fees', 'amount' => null, 'note' => 'not recorded; transport, lodging and meals extra']
                : ['lead' => 'Admissions', 'amount' => $profile['currency'].' '.number_format($candidate['admissions'], 0),
                    'note' => 'for '.$profile['travellers'].' '.($profile['travellers'] === 1 ? 'traveller' : 'travellers').' · transport, lodging, meals extra'];

            return [
                'kind' => 'destination', 'key' => 'destination-'.$model->id, 'title' => $model->name,
                'place' => $model->province ?: $model->name, 'price' => $price,
                'image' => $this->image($model->id, $candidate['top']->modelKeys()) ?? $this->catalogImage($model->id),
                'subtitle' => trim(implode(' · ', array_filter([ucfirst((string) $model->destination_type), $model->province]))),
                'duration_days' => $candidate['days'], 'difficulty' => null, 'budget' => $budget,
                'description' => Str::limit((string) $description, 180),
                'accommodation' => null, 'reasons' => array_slice($reasons, 0, 3), 'score' => round($score, 4),
                'existing' => $existing !== null, 'action' => $action,
            ];
        }

        $package = $candidate['package'];
        if ($profile['difficulty'] !== null) {
            $fit = $this->difficultyFit($model->difficulty, $profile['difficulty']);
            $reasons[] = $fit >= 1.0 ? 'Graded '.$model->difficulty.', matching your preferred difficulty'
                : ($fit < 0.5 ? 'Graded '.$model->difficulty.', harder than your preferred '.$profile['difficulty'].' level' : 'Graded '.$model->difficulty);
        }
        if ($profile['trek_share'] !== null && $profile['trek_share'] > 0) {
            $reasons[] = 'You have planned treks before';
        }
        if ($profile['typical_days'] !== null && abs($candidate['days'] - $profile['typical_days']) <= 2) {
            $reasons[] = 'Fits your usual '.$profile['typical_days'].'-day trips';
        }
        if ($reasons === []) {
            $reasons[] = ($model->isHike() ? 'Day hike' : 'Multi-day trek').' with a day-by-day stage plan';
        }
        $budget = 'Not estimated: permits, lodging, food and guides are paid separately';
        $price = ['lead' => 'Costs', 'amount' => null, 'note' => 'not estimated; permits, lodging and food extra'];
        if ($profile['nationality'] === 'nepali') {
            // Published prices are foreigner rates. Only a travel package carries a local one.
            if ($package instanceof TravelPackage && ($local = LocalPrice::for($package))) {
                $budget = ($local['estimated'] ? 'Local estimate ' : 'Local rate ').LocalPrice::text($local).' per person';
                $price = ['lead' => $local['estimated'] ? 'Local estimate' : 'Local rate', 'amount' => LocalPrice::text($local), 'note' => 'per person'];
            }
        } elseif ($profile['nationality'] === 'foreigner' && $package?->published_price !== null) {
            $budget = 'Published package from '.$package->price_currency.' '.number_format((float) $package->published_price, 0).' per person ('.$package->source_name.')';
            $price = ['lead' => 'From', 'amount' => $package->price_currency.' '.number_format((float) $package->published_price, 0), 'note' => 'per person · published package'];
        }

        return [
            'kind' => 'trek', 'route_type' => $model->route_type, 'key' => 'trek-'.($model->linked_route_id ?? $model->id), 'title' => $model->name,
            'place' => $model->region, 'price' => $price,
            // The trek's own package photo says more than a photo of the town it starts from.
            'image' => $this->packageImage($model) ?? $this->image($model->destination_id, []) ?? $this->catalogImage($model->destination_id),
            'subtitle' => trim(implode(' · ', array_filter([$model->isHike() ? 'Hike' : 'Trek', $model->region]))),
            'duration_days' => $candidate['days'], 'difficulty' => $model->difficulty, 'budget' => $budget,
            'description' => Str::limit((string) $model->description, 180),
            'accommodation' => $package?->accommodation_summary,
            'max_altitude_m' => $model->max_altitude_m,
            'reasons' => array_slice($reasons, 0, 3), 'score' => round($score, 4), 'existing' => $existing !== null,
            'action' => $existing === null ? ['label' => 'View itinerary', 'method' => 'get', 'url' => route('treks.show', $model)]
                : $this->existingAction($existing),
        ];
    }

    /** A licensed photo of the destination or one of its top places, when the catalog has one. */
    private function image(?int $destinationId, array $attractionIds): ?array
    {
        if ($destinationId === null && $attractionIds === []) {
            return null;
        }
        $media = PlaceMedia::where('is_active', true)->where('media_type', 'photo')
            ->where(fn ($query) => $query->when($destinationId, fn ($q) => $q->orWhere('destination_id', $destinationId))
                ->when($attractionIds !== [], fn ($q) => $q->orWhereIn('attraction_id', $attractionIds)))
            ->orderByRaw('CASE WHEN destination_id IS NOT NULL THEN 0 ELSE 1 END')->orderByDesc('is_primary')->orderBy('id')->first();
        $url = $media?->displayUrl();

        return $url === null ? null : ['url' => $url, 'credit' => $media->formattedAttribution()];
    }

    /** The photo kept on a catalog attraction itself, used when the destination has no media record. */
    private function catalogImage(?int $destinationId): ?array
    {
        if ($destinationId === null) {
            return null;
        }
        $url = Attraction::where('destination_id', $destinationId)->where('is_active', true)->whereNull('merged_into_attraction_id')
            ->whereNotNull('commons_image_url')->where('commons_image_url', '!=', '')
            ->orderByDesc('quality_score')->orderBy('id')->value('commons_image_url');
        if ($url === null) {
            return null;
        }
        // Wikimedia serves a resized copy on request; the originals are several megabytes each.
        $resize = str_contains($url, '/wiki/Special:FilePath/') && ! str_contains($url, '?');

        return ['url' => $resize ? $url.'?width=640' : $url, 'credit' => null];
    }

    private function packageImage(TrekkingRoute $route): ?array
    {
        $image = TravelPackage::visible()->where('linked_route_id', $route->linked_route_id ?? $route->id)
            ->whereHas('primaryImage')->with('primaryImage')->orderByDesc('id')->first()?->primaryImage;
        $url = $image?->thumbnail_url ?? $image?->image_url;

        return $url === null ? null : ['url' => $url, 'credit' => null];
    }

    private function existingAction(array $existing): array
    {
        $trip = $existing['trip'];

        return $existing['version'] !== null
            ? ['label' => 'View itinerary', 'method' => 'get', 'url' => route('traveler.itineraries.show', [$trip, $existing['version']->id]), 'note' => 'Opens the itinerary you already saved']
            : ['label' => 'View itinerary', 'method' => 'get', 'url' => route('traveler.trips.show', $trip), 'note' => 'Opens your saved trip; generate its itinerary there'];
    }

    private function destinationDays(int $places, int $perDay, ?int $typical): int
    {
        $byCatalog = max(1, min(4, (int) ceil($places / $perDay)));

        return $typical === null ? $byCatalog : max(1, min($byCatalog, $typical, 7));
    }

    private function durationFit(int $days, ?int $typical): ?float
    {
        return $typical === null ? null : max(0.0, 1 - abs($days - $typical) / max($days, $typical));
    }

    private function difficultyFit(?string $difficulty, ?string $preferred): ?float
    {
        $rank = TrekPlanner::DIFFICULTY_RANK;
        if ($preferred === null || ! isset($rank[$difficulty ?? ''], $rank[$preferred])) {
            return null;
        }
        $gap = $rank[$difficulty] - $rank[$preferred];

        return match (true) {
            $gap === 0 => 1.0,
            $gap < 0 => 0.7,
            $gap === 1 => 0.3,
            default => 0.0,
        };
    }

    private function budgetFit(?float $admissions, ?float $perDay, int $days): ?float
    {
        if ($admissions === null || $perDay === null || $perDay <= 0) {
            return null;
        }

        return max(0.0, 1 - min(1.0, $admissions / ($perDay * $days)));
    }
}
