<?php

namespace App\Services\Recommendations;

use App\Models\InterestTag;
use App\Models\TravelPackage;
use App\Models\TravelPackageLocalPrice;
use App\Models\User;
use App\Services\TravelHistory;
use App\Services\TravelPackages\LocalPrice;
use App\Services\TripLifecycle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orders the published travel packages for one traveller and says why. It only reads the catalog and the
 * traveller's own records. It never creates, changes or feeds an itinerary; the planner does not use it.
 */
final class PackageRecommendationService
{
    public function __construct(private TravelHistory $history) {}

    /**
     * Packages that satisfy every filter, as facts keyed by package ID.
     *
     * @param  array{q?: ?string, type?: ?string, region?: ?string, duration?: ?string, budget?: ?numeric, pace?: ?string, interests?: list<int>, saved?: bool, visitor?: ?string}  $filters
     */
    public function matching(array $filters, ?User $user = null): Collection
    {
        [$low, $high] = config('package_recommendations.durations')[$filters['duration'] ?? ''] ?? [null, null];
        $term = $this->normalize($filters['q'] ?? '');
        $interests = $filters['interests'] ?? [];
        $threshold = config('package_recommendations.interest_threshold');
        $saved = empty($filters['saved']) ? null : ($user ? $this->activity($user)->whereNotNull('saved_at')->keys()->flip() : collect());

        // A Nepali traveller is matched on local rates, in rupees; everyone else on the published price.
        $local = ($filters['visitor'] ?? null) === 'nepali';
        // With no nationality no price applies, so none may sort or explain a result.
        $hidden = array_key_exists('visitor', $filters) && ! $filters['visitor'];
        $packages = collect($this->index())->map(fn (array $package) => match (true) {
            $hidden => ['price' => null, 'currency' => null] + $package,
            $local => ['price' => $package['local'], 'currency' => 'NPR'] + $package,
            default => $package,
        });

        return $packages->filter(fn (array $package, int $id) => ($term === '' || str_contains($package['search'], $term))
            && (empty($filters['type']) || $package['type'] === $filters['type'])
            && (empty($filters['region']) || $package['region'] === $filters['region'])
            && ($low === null || ($package['days'] !== null && $package['days'] >= $low && ($high === null || $package['days'] <= $high)))
            && (empty($filters['budget']) || ($package['price'] !== null && $package['currency'] === ($local ? 'NPR' : 'USD') && $package['price'] <= (float) $filters['budget']))
            && (empty($filters['pace']) || $package['pace'] === $filters['pace'])
            && ($interests === [] || array_filter($interests, fn ($tag) => ($package['interests'][$tag] ?? 0) >= $threshold) !== [])
            && ($saved === null || $saved->has($id)));
    }

    /**
     * The best packages for the traveller among those matching the filters.
     *
     * @return array{personalized: bool, items: list<array{id: int, score: float, strong: bool, reason: string}>}
     */
    public function recommend(?User $user, array $filters = [], ?int $limit = null): array
    {
        $limit ??= (int) config('package_recommendations.limit');
        $profile = $this->profile($user, $filters);
        $popularity = $this->popularity();
        $rows = [];
        foreach ($this->matching($filters, $user) as $id => $package) {
            [$score, $reasons] = $this->score($id, $package, $profile);
            $popular = $popularity[$id] ?? 0.0;
            $strong = $score >= config('package_recommendations.strong_match') && $reasons !== [];
            $rows[] = ['id' => $id, 'strong' => $strong, 'popular' => $popular, 'region' => $package['region'], 'days' => $package['days'],
                'pace' => $package['pace'], 'type' => $package['type'], 'fit' => $reasons === [] ? 0.0 : $score, 'price' => $package['price'], 'score' => round($score + $popular * config('package_recommendations.popularity_bonus'), 4),
                'reason' => $reasons !== [] ? implode(' · ', array_slice($reasons, 0, 3)) : $this->fallbackReason($package, $popular)];
        }
        // Strong matches by score. Everything else by popularity, then what still fits best, then the easiest and cheapest introductions.
        $effort = ['relaxed' => 0, 'balanced' => 1, 'packed' => 2];
        usort($rows, fn ($a, $b) => $b['strong'] <=> $a['strong']
            ?: ($a['strong'] ? 0 : $b['popular'] <=> $a['popular'])
            ?: $b['fit'] <=> $a['fit']
            ?: ($effort[$a['pace']] ?? 3) <=> ($effort[$b['pace']] ?? 3)
            ?: ($a['price'] ?? INF) <=> ($b['price'] ?? INF)
            ?: ($a['days'] ?? 999) <=> ($b['days'] ?? 999)
            ?: $a['id'] <=> $b['id']);
        $items = $this->varied($rows, $limit, ! empty($filters['region']));

        return ['personalized' => in_array(true, array_column($items, 'strong'), true),
            'items' => array_map(fn ($row) => array_intersect_key($row, array_flip(['id', 'score', 'strong', 'reason'])), $items)];
    }

    public function recordView(User $user, TravelPackage $package): void
    {
        DB::table('travel_package_activity')->upsert(
            [['user_id' => $user->id, 'travel_package_id' => $package->id, 'view_count' => 1, 'viewed_at' => now()]],
            ['user_id', 'travel_package_id'],
            ['view_count' => DB::raw('travel_package_activity.view_count + 1'), 'viewed_at' => now()]);
    }

    public function setSaved(User $user, TravelPackage $package, bool $saved): void
    {
        DB::table('travel_package_activity')->updateOrInsert(['user_id' => $user->id, 'travel_package_id' => $package->id],
            ['saved_at' => $saved ? now() : null]);
    }

    /** @return Collection<int, object> the traveller's views and saves by package ID */
    public function activity(User $user): Collection
    {
        return DB::table('travel_package_activity')->where('user_id', $user->id)->get()->keyBy(fn ($row) => (int) $row->travel_package_id);
    }

    /** What the traveller wants. Filters they just chose win over their next trip, which wins over their profile and past trips. */
    private function profile(?User $user, array $filters): array
    {
        $profile = ['interests' => array_fill_keys($filters['interests'] ?? [], 1.0), 'destinations' => [], 'past' => [], 'days' => null, 'day_source' => null,
            'budget' => null, 'pace' => $filters['pace'] ?? null, 'difficulty' => null, 'history' => [], 'saved' => []];
        if ($user) {
            $history = $this->history->for($user);
            $next = $user->trips()->with(['destinations:id,name', 'primaryDestination:id,name', 'interests'])
                ->inState(...TripLifecycle::EDITABLE)->whereDate('end_date', '>=', today())->latest('id')->first();
            $latest = $next ?? $user->trips()->whereNull('archived_at')->latest('id')->first();
            $weights = fn ($tags, string $pivot) => $tags->where('is_active', true)->mapWithKeys(fn ($tag) => [$tag->id => (float) $tag->pivot->{$pivot}])->filter(fn ($weight) => $weight > 0)->all();
            $profile['interests'] = $profile['interests'] ?: $weights($user->defaultInterests()->get(), 'weight')
                ?: ($next ? $weights($next->interests, 'importance_weight') : []);
            $profile['destinations'] = $next ? ($next->destinations->pluck('name')->all() ?: array_filter([$next->primaryDestination?->name])) : [];
            $profile['past'] = $history['destinations'];
            $profile['days'] = $next ? (int) $next->start_date->diffInDays($next->end_date) + 1 : $history['typical_days'];
            $profile['day_source'] = $next ? 'planned' : 'past';
            $profile['pace'] ??= $next?->travel_pace ?? $user->preferences?->default_travel_pace;
            $profile['difficulty'] = empty($filters['pace']) ? $user->preferences?->preferred_trek_difficulty : null;
            // Package prices are per person in their own currency. Other currencies are not converted, so they say nothing.
            if ($latest?->budget_amount !== null && (float) $latest->budget_amount > 0) {
                $profile['budget'] = ['currency' => $latest->budget_currency, 'amount' => (float) $latest->budget_amount / max(1, (int) $latest->traveler_count)];
            }
            $index = $this->index();
            foreach ($history['interests'] as $key => $weight) {
                $profile['history'][(int) Str::after($key, 'tag-')] = $weight;
            }
            foreach ($this->activity($user) as $id => $row) {
                if (! isset($index[$id])) {
                    continue;
                }
                if ($row->saved_at) {
                    $profile['saved'][$id] = true;
                }
                foreach ($index[$id]['interests'] as $tag => $share) {
                    $profile['history'][$tag] = ($profile['history'][$tag] ?? 0) + $share * ($row->saved_at ? 0.5 : 0.1 * min(3, (int) $row->view_count));
                }
            }
        }
        if (! empty($filters['duration'])) {
            $profile['days'] = null; // Every package shown already has the chosen length.
        }

        return $profile;
    }

    /** @return array{float, list<string>} score from 0 to 1 and reasons, strongest first */
    private function score(int $id, array $package, array $profile): array
    {
        $values = $reasons = [];
        if ($profile['interests']) {
            $values['interest'] = $this->coverage($profile['interests'], $package['interests']);
            $matched = array_filter(array_intersect_key($package['interests'], $profile['interests']), fn ($share) => $share >= config('package_recommendations.interest_threshold'));
            if ($matched) {
                uksort($matched, fn ($a, $b) => $profile['interests'][$b] * $matched[$b] <=> $profile['interests'][$a] * $matched[$a] ?: $a <=> $b);
                $reasons[] = 'Matches: '.implode(', ', array_map(fn ($tag) => $this->tags()[$tag]['name'], array_slice(array_keys($matched), 0, 2)));
            }
        }
        if ($profile['destinations'] || $profile['past']) {
            [$planned, $name] = $this->destination($profile['destinations'], $package);
            [$past, $pastName] = $this->destination($profile['past'], $package);
            // With a trip planned its destination decides; a past destination is a weaker hint.
            $values['destination'] = max($planned, $past * ($profile['destinations'] ? 0.5 : 0.8));
            if ($planned >= 0.5) {
                $reasons[] = 'Goes to '.$name.', like your planned trip';
            } elseif ($past >= 0.5) {
                $reasons[] = 'Goes to '.$pastName.', where you have travelled before';
            }
        }
        if ($profile['days'] && $package['days']) {
            $values['duration'] = 1 - abs($package['days'] - $profile['days']) / max($package['days'], $profile['days']);
            if ($values['duration'] >= 0.75) {
                $reasons[] = $profile['day_source'] === 'planned' ? "Fits your {$profile['days']}-day trip" : 'About as long as your past trips';
            }
        }
        if ($profile['budget'] && $package['price'] !== null && $package['currency'] === $profile['budget']['currency']) {
            $values['budget'] = min(1.0, $profile['budget']['amount'] / max(1, $package['price']));
            if ($values['budget'] >= 1.0) {
                $reasons[] = 'Within your budget';
            }
        }
        $trek = in_array($package['type'], ['trek', 'expedition'], true);
        $wanted = $trek && $profile['difficulty'] ? (config('package_recommendations.pace')[$profile['difficulty']] ?? $profile['pace']) : $profile['pace'];
        if ($wanted && $package['pace']) {
            $steps = ['relaxed' => 0, 'balanced' => 1, 'packed' => 2];
            $values['pace'] = 1 - abs(($steps[$wanted] ?? 1) - $steps[$package['pace']]) / 2;
            if ($values['pace'] === 1.0 || $values['pace'] === 1) {
                $reasons[] = 'Suits a '.$wanted.' pace';
            }
        }
        if (array_sum($profile['history']) > 0) {
            $values['history'] = $this->coverage($profile['history'], $package['interests']);
            if ($values['history'] >= 0.5) {
                $reasons[] = 'Similar to trips and places you liked';
            }
        }
        $weights = array_intersect_key(config('package_recommendations.weights'), $values);
        $score = $weights ? array_sum(array_map(fn ($name) => $values[$name] * $weights[$name], array_keys($weights))) / array_sum($weights) : 0.0;
        if (isset($profile['saved'][$id])) {
            $score = min(1.0, max($score, (float) config('package_recommendations.strong_match')) + config('package_recommendations.saved_bonus'));
            array_unshift($reasons, 'You saved this package');
        }

        return [$score, $reasons];
    }

    /** How much of what the traveller likes the package offers. */
    private function coverage(array $wanted, array $offered): float
    {
        $total = array_sum($wanted);

        return $total > 0 ? array_sum(array_map(fn ($tag) => $wanted[$tag] * ($offered[$tag] ?? 0), array_keys($wanted))) / $total : 0.0;
    }

    /** @return array{float, ?string} best share of the package spent at one of the destinations, and which */
    private function destination(array $names, array $package): array
    {
        $best = [0.0, null];
        foreach ($names as $name) {
            $needle = $this->normalize($name);
            $share = $needle === '' ? 0.0 : (str_contains($package['area'], $needle) ? 1.0
                : count(array_filter($package['stops'], fn ($stop) => str_contains($stop, $needle))) / max(1, count($package['stops'])));
            $best = $share > $best[0] ? [$share, $name] : $best;
        }

        return $best;
    }

    /** Keep the order, but let other regions in before one region fills the list, and other kinds of package when nothing matches strongly. */
    private function varied(array $rows, int $limit, bool $oneRegion): array
    {
        $picked = $held = $counts = $types = [];
        foreach ($rows as $row) {
            $region = $row['region'] ?? '';
            $full = fn (array $seen, string $key) => ($seen[$key] ?? 0) >= config('package_recommendations.per_group');
            if ((! $oneRegion && $full($counts, $region)) || (! $row['strong'] && $full($types, $row['type']))) {
                $held[] = $row;

                continue;
            }
            // A held strong match still beats a package that does not match.
            if (! $row['strong'] && $held && $held[0]['strong']) {
                break;
            }
            $counts[$region] = ($counts[$region] ?? 0) + 1;
            $types[$row['type']] = ($types[$row['type']] ?? 0) + 1;
            $picked[] = $row;
            if (count($picked) === $limit) {
                return $picked;
            }
        }
        $chosen = array_flip(array_column($picked, 'id'));

        return array_slice([...$picked, ...array_filter($rows, fn ($row) => ! isset($chosen[$row['id']]))], 0, $limit);
    }

    private function fallbackReason(array $package, float $popular): string
    {
        if ($popular > 0) {
            return 'Popular with other travellers';
        }
        $kind = ['relaxed' => 'Easy', 'balanced' => 'Moderate', 'packed' => 'Challenging'][$package['pace']] ?? null;

        return trim(($kind ? $kind.' ' : '').($package['days'] ? $package['days'].'-day ' : '').strtolower(TravelPackage::TYPES[$package['type']] ?? 'package'))
            .($package['region'] ? ' in '.$package['region'] : '').' to start with';
    }

    /** @return array<int, float> travellers who viewed (1) or saved (3) each package, scaled to 1 */
    private function popularity(): array
    {
        $counts = DB::table('travel_package_activity')->groupBy('travel_package_id')
            ->selectRaw('travel_package_id, SUM(CASE WHEN saved_at IS NOT NULL THEN 3 WHEN view_count > 0 THEN 1 ELSE 0 END) AS points')
            ->pluck('points', 'travel_package_id')->map(fn ($points) => (float) $points)->filter();

        return $counts->isEmpty() ? [] : $counts->map(fn ($points) => $points / $counts->max())->all();
    }

    /** @return array<int, array{name: string, slug: string}> */
    private function tags(): array
    {
        return once(fn () => InterestTag::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn ($tag) => [$tag->id => ['name' => $tag->name, 'slug' => $tag->slug]])->all());
    }

    /** @return array<int, array> facts of every published package; rebuilt when a package, tag or this configuration changes */
    private function index(): array
    {
        return once(function () {
            $version = sha1(json_encode([TravelPackage::visible()->count(), TravelPackage::max('updated_at'), TravelPackageLocalPrice::count(), TravelPackageLocalPrice::max('updated_at'), $this->tags(), config('package_recommendations'), config('local_pricing')]));

            return Cache::remember('package-recommendations.'.$version, now()->addMinutes((int) config('package_recommendations.cache_minutes')), fn () => $this->build());
        });
    }

    private function build(): array
    {
        $ids = array_column(array_map(fn ($id, $tag) => [$tag['slug'], $id], array_keys($this->tags()), $this->tags()), 1, 0);
        $places = config('package_recommendations.region_places');
        $index = [];
        $packages = TravelPackage::visible()->with('localPrice', 'days:id,travel_package_id,source_order,title,route_text,description,to_name')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'package_type', 'source_categories', 'region', 'duration_days', 'difficulty', 'transport_summary', 'published_price', 'price_currency']);
        foreach ($packages as $package) {
            $title = $this->normalize($package->name);
            $stops = $package->days->map(fn ($day) => $this->normalize($day->title.' '.$day->route_text.' '.$day->to_name))->all();
            $texts = $package->days->map(fn ($day) => ' '.$this->normalize($day->description).' ')->all();
            $shares = [];
            foreach (config('package_recommendations.interest_words') as $slug => $words) {
                if (! isset($ids[$slug])) {
                    continue;
                }
                $count = fn (string $text) => array_sum(array_map(fn ($word) => substr_count(' '.$text.' ', ' '.$word.' '), $words));
                // A day named after the interest is about it; one passing mention in its description is not.
                $days = array_map(fn ($stop, $text) => $count($stop) > 0 ? 1.0 : [0, 0.25][$count($text)] ?? 0.7, $stops, $texts);
                $share = $count($title) > 0 ? 1.0 : ($days ? array_sum($days) / count($days) : 0.0);
                $share = max($share, config('package_recommendations.type_interests')[$package->package_type][$slug] ?? 0);
                if ($share > 0) {
                    $shares[$ids[$slug]] = round($share, 3);
                }
            }
            $index[$package->id] = [
                'type' => $package->package_type, 'region' => $package->region, 'days' => $package->duration_days,
                'price' => $package->published_price === null ? null : (float) $package->published_price, 'currency' => $package->price_currency, 'local' => LocalPrice::for($package)['min'] ?? null,
                'pace' => config('package_recommendations.pace')[$package->difficulty] ?? null, 'interests' => $shares, 'stops' => $stops,
                'area' => $this->normalize($package->name.' '.$package->region.' '.implode(' ', $places[$package->region] ?? [])),
                'search' => $this->normalize($package->name.' '.$package->region.' '.implode(' ', $places[$package->region] ?? [])).' '.implode(' ', $stops),
            ];
        }

        return $index;
    }

    private function normalize(?string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $text))));
    }
}
