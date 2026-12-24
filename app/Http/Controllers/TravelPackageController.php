<?php

namespace App\Http\Controllers;

use App\Models\InterestTag;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\User;
use App\Services\CurrencyConverter;
use App\Services\Recommendations\PackageRecommendationService;
use App\Services\TravelPackages\LocalPrice;
use App\Services\TravelPackages\TrekCatalog;
use App\Services\TravelPackages\VisitorType;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public pages for treks and packages: reviewed packages, plus mapped routes no package describes. */
class TravelPackageController extends Controller
{
    public function __construct(private PackageRecommendationService $recommendations, private CurrencyConverter $converter, private TrekCatalog $treks) {}

    public function index(Request $request): View
    {
        $filters = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in([...array_keys(TravelPackage::TYPES), 'hike'])],
            'region' => ['nullable', 'string', 'max:120'],
            'duration' => ['nullable', Rule::in(array_keys(config('package_recommendations.durations')))],
            'budget' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'pace' => ['nullable', Rule::in(array_values(config('package_recommendations.pace')))],
            'interests' => ['nullable', 'array', 'max:20'],
            'interests.*' => ['integer', 'distinct'],
            'saved' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(['all'])],
        ]));
        $filters['interests'] = array_map(intval(...), array_values($filters['interests'] ?? []));
        $traveler = $this->traveler($request);
        $visitor = VisitorType::current();
        $currency = $visitor === 'foreigner' ? $this->currency($request) : 'NPR';
        // Local rates are rupees. A foreign visitor's budget is typed in the chosen currency and compared in US dollars.
        if (! $visitor) {
            unset($filters['budget']); // There is no price to compare it with.
        }
        $search = isset($filters['budget']) && $visitor === 'foreigner' ? ['budget' => $this->converter->convert((float) $filters['budget'], $currency, 'USD')] + $filters : $filters;
        $search['visitor'] = $visitor;
        $type = $filters['type'] ?? null;
        $matching = $this->recommendations->matching($type === 'hike' ? array_diff_key($search, ['type' => 1]) : $search, $traveler);
        if ($type === 'hike') {
            $matching = $matching->only($this->treks->hikePackageIds()->all());
        }
        $routes = $this->treks->matching($filters);
        // Day hikes are few and mostly mapped routes, so they are always listed in full.
        $all = ($filters['view'] ?? null) === 'all' || $type === 'hike' || ! empty($filters['saved']);
        $recommended = $all ? null : $this->recommendations->recommend($traveler, $search);
        $reasons = array_column($recommended['items'] ?? [], 'reason', 'id');
        $query = TravelPackage::visible()->with('primaryImage', 'localPrice');

        return view('packages.index', [
            'packages' => $all
                ? $this->page($request, TravelPackage::whereKey($matching->keys())->get(['id', 'name']), $routes)
                : $query->whereKey(array_keys($reasons))->get()->sortBy(fn ($package) => array_search($package->id, array_keys($reasons), true))->values(),
            'all' => $all,
            'currency' => $currency,
            'visitor' => $visitor,
            'price' => fn (TravelPackage $package) => $this->price($package, $visitor, $currency),
            'routePrice' => fn (TrekkingRoute $route) => $visitor === 'foreigner' ? $this->treks->reference($route) : null,
            'total' => $matching->count() + $routes->count(),
            'reasons' => $reasons,
            'personalized' => $recommended['personalized'] ?? false,
            'filters' => array_filter($filters),
            'regions' => TravelPackage::visible()->whereNotNull('region')->distinct()->pluck('region')
                ->merge($this->treks->routesWithoutPackage()->pluck('region'))->filter()->unique()->sort()->values(),
            'interests' => InterestTag::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'hasSaved' => $traveler && $this->recommendations->activity($traveler)->whereNotNull('saved_at')->isNotEmpty(),
            'mapConfig' => in_array($type, ['trek', 'hike'], true) ? TrekController::overviewMap(
                TrekkingRoute::where('is_active', true)->where('route_type', $type)->whereNull('linked_route_id')->with('stages')->orderBy('name')->get()) : null,
        ]);
    }

    /** One page of packages and unmatched routes together, in name order. */
    private function page(Request $request, $packages, $routes): LengthAwarePaginator
    {
        $entries = $packages->toBase()->concat($routes)->sortBy(fn ($entry) => mb_strtolower($entry->name))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $shown = $entries->forPage($page, 24);
        $full = TravelPackage::with('primaryImage', 'localPrice')
            ->whereKey($shown->whereInstanceOf(TravelPackage::class)->pluck('id'))->get()->keyBy('id');

        return new LengthAwarePaginator(
            $shown->map(fn ($entry) => $entry instanceof TravelPackage ? $full[$entry->id] : $entry)->values(),
            $entries->count(), 24, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    public function save(Request $request, TravelPackage $package): RedirectResponse
    {
        abort_unless($package->is_published && $package->isReviewed(), 404);
        $this->recommendations->setSaved($request->user(), $package, true);

        return back()->with('status', 'Package saved.');
    }

    public function unsave(Request $request, TravelPackage $package): RedirectResponse
    {
        // A saved package may be removed even after it is unpublished.
        $this->recommendations->setSaved($request->user(), $package, false);

        return back()->with('status', 'Package removed from your saved packages.');
    }

    /** The visitor's chosen display currency, remembered for the session. */
    private function currency(Request $request): string
    {
        $allowed = config('package_recommendations.display_currencies');
        if (in_array($request->query('currency'), $allowed, true)) {
            $request->session()->put('display_currency', $request->query('currency'));
        }
        $currency = $request->session()->get('display_currency');
        if (! in_array($currency, $allowed, true) || $currency === $allowed[0]) {
            return $allowed[0];
        }

        return $this->converter->convert(1.0, $allowed[0], $currency) === null ? $allowed[0] : $currency;
    }

    /** @return array{text: string, lead: string, note: ?string}|null */
    private function price(TravelPackage $package, ?string $visitor, string $currency): ?array
    {
        if (! $visitor) {
            return null;
        }
        if ($visitor === 'nepali') {
            $local = LocalPrice::for($package);

            return $local ? ['text' => LocalPrice::text($local), 'lead' => $local['estimated'] ? 'Local estimate' : 'Local rate', 'note' => $local['note']] : null;
        }
        if (($text = $package->priceText()) === null) {
            return null;
        }
        $amount = $package->price_currency === $currency ? null
            : $this->converter->convert((float) $package->published_price, $package->price_currency, $currency);

        return $amount === null ? ['text' => $text, 'lead' => 'Foreign visitor, from', 'note' => null] : [
            'text' => $currency.' '.number_format($amount),
            'lead' => 'Foreign visitor, from about',
            'note' => 'Converted from '.$text.' at the Nepal Rastra Bank rate of '.CarbonImmutable::parse($this->converter->rates()['date'])->format('j M Y'),
        ];
    }

    private function traveler(Request $request): ?User
    {
        return $request->user()?->hasRole('traveler') ? $request->user() : null;
    }

    public function show(Request $request, TravelPackage $package): View
    {
        abort_unless($package->is_published && $package->isReviewed(), 404);
        $traveler = $this->traveler($request);
        if ($traveler) {
            $this->recommendations->recordView($traveler, $package);
        }
        $package->load(['days', 'images', 'localPrice', 'linkedRoute.stages']);
        $route = $package->linkedRoute?->is_active ? $package->linkedRoute : null;

        $visitor = VisitorType::current();
        $currency = $visitor === 'foreigner' ? $this->currency($request) : 'NPR';

        return view('packages.show', [
            'package' => $package,
            'photos' => $package->images->sortBy(fn ($image) => [$image->day_number !== null, $image->source_order])->map(fn ($image) => [
                'src' => $image->image_url, 'thumb' => $image->thumbnail_url ?? $image->image_url,
                'alt' => $image->alt_text ?? $image->caption ?? $package->name, 'caption' => $image->caption,
                'credit' => $image->creator || $image->license ? ($image->creator ?? 'creator not stated') : null,
                'creditUrl' => null, 'license' => $image->license, 'licenseUrl' => $image->license_url,
            ])->values()->all(),
            'route' => $route,
            'routeDays' => $route?->stages->groupBy('day_number'),
            'mapConfig' => $route ? ['tiles' => config('geographic.tiles'), 'trek' => TrekController::stageMap($route)] : null,
            'currency' => $currency,
            'visitor' => $visitor,
            'price' => $this->price($package, $visitor, $currency),
            'traveler' => $traveler,
            'saved' => $traveler && $this->recommendations->activity($traveler)->get($package->id)?->saved_at !== null,
            'dayImages' => $package->images->whereNotNull('day_number')->groupBy('day_number'),
        ]);
    }
}
