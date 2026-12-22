<?php

namespace App\Http\Controllers;

use App\Models\InterestTag;
use App\Models\TravelPackage;
use App\Models\User;
use App\Services\Recommendations\PackageRecommendationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public pages for travel packages an administrator has reviewed and published. */
class TravelPackageController extends Controller
{
    public function __construct(private PackageRecommendationService $recommendations) {}

    public function index(Request $request): View
    {
        $filters = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(array_keys(TravelPackage::TYPES))],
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
        $matching = $this->recommendations->matching($filters, $traveler);
        $all = ($filters['view'] ?? null) === 'all' || ! empty($filters['saved']);
        $recommended = $all ? null : $this->recommendations->recommend($traveler, $filters);
        $reasons = array_column($recommended['items'] ?? [], 'reason', 'id');
        $query = TravelPackage::visible()->with('primaryImage');

        return view('packages.index', [
            'packages' => $all
                ? $query->whereKey($matching->keys())->orderBy('name')->orderBy('id')->paginate(24)->withQueryString()
                : $query->whereKey(array_keys($reasons))->get()->sortBy(fn ($package) => array_search($package->id, array_keys($reasons), true))->values(),
            'all' => $all,
            'total' => $matching->count(),
            'reasons' => $reasons,
            'personalized' => $recommended['personalized'] ?? false,
            'filters' => array_filter($filters),
            'regions' => TravelPackage::visible()->whereNotNull('region')->distinct()->orderBy('region')->pluck('region'),
            'interests' => InterestTag::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'hasSaved' => $traveler && $this->recommendations->activity($traveler)->whereNotNull('saved_at')->isNotEmpty(),
        ]);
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
        $package->load(['days', 'images', 'linkedRoute:id,name,slug,is_active']);

        return view('packages.show', [
            'package' => $package,
            'traveler' => $traveler,
            'saved' => $traveler && $this->recommendations->activity($traveler)->get($package->id)?->saved_at !== null,
            'gallery' => $package->images->whereNull('day_number')->values()->whenEmpty(fn () => $package->images->take(1)),
            'dayImages' => $package->images->whereNotNull('day_number')->groupBy('day_number'),
            'missing' => $package->missingFields(),
        ]);
    }
}
