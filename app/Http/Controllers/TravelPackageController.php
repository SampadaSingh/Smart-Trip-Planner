<?php

namespace App\Http\Controllers;

use App\Models\TravelPackage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public pages for travel packages an administrator has reviewed and published. */
class TravelPackageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(array_keys(TravelPackage::TYPES))],
            'region' => ['nullable', 'string', 'max:120'],
        ]);

        return view('packages.index', [
            'packages' => TravelPackage::visible()->with('primaryImage')
                ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('package_type', $type))
                ->when($filters['region'] ?? null, fn ($query, $region) => $query->where('region', $region))
                ->orderBy('name')->orderBy('id')->paginate(24)->withQueryString(),
            'filters' => $filters,
            'regions' => TravelPackage::visible()->whereNotNull('region')->distinct()->orderBy('region')->pluck('region'),
        ]);
    }

    public function show(TravelPackage $package): View
    {
        abort_unless($package->is_published && $package->isReviewed(), 404);
        $package->load(['days', 'images', 'linkedRoute:id,name,slug,is_active']);

        return view('packages.show', [
            'package' => $package,
            'gallery' => $package->images->whereNull('day_number')->values()->whenEmpty(fn () => $package->images->take(1)),
            'dayImages' => $package->images->whereNotNull('day_number')->groupBy('day_number'),
            'missing' => $package->missingFields(),
        ]);
    }
}
