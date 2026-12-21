<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Curated attractions and imported OSM source records stay separate: they are
 * listed on two tabs and link to their own existing review tools. Quick edits
 * post to the existing admin.geographic.attractions.update route.
 */
class PlaceController extends Controller
{
    use RendersAdminModals;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'view' => ['nullable', 'in:attractions,sources'],
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer'],
            'destination' => ['nullable', 'integer'],
            'verification' => ['nullable', 'string', 'max:40'],
            'readiness' => ['nullable', Rule::in(Attraction::READINESS_STATES)],
        ]);
        $view = $filters['view'] ?? 'attractions';
        $like = isset($filters['q']) ? '%'.addcslashes($filters['q'], '%_\\').'%' : null;

        if ($view === 'sources') {
            $records = Place::query()
                ->select(['id', 'osm_type', 'osm_id', 'name', 'name_en', 'names', 'place_category_id', 'subcategory', 'latitude', 'longitude', 'coordinate_source', 'city', 'source_license', 'is_stale', 'last_synced_at', 'merged_into_place_id'])
                ->with('category:id,name')
                ->whereNull('merged_into_place_id')
                ->when($like, fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('name_en', 'like', $like)))
                ->when($filters['category'] ?? null, fn ($query, $id) => $query->where('place_category_id', $id))
                ->orderBy('id')
                // Over 100k source rows: a simple paginator avoids an expensive total count per page.
                ->simplePaginate(25)
                ->withQueryString();
            $categories = PlaceCategory::orderBy('name')->get(['id', 'name']);
        } else {
            $records = Attraction::query()
                ->select(['id', 'destination_id', 'category_id', 'name', 'slug', 'latitude', 'longitude', 'coordinate_source', 'verification_status', 'readiness_status', 'source_provider', 'data_source', 'source_name', 'source_url', 'source_license', 'osm_type', 'osm_id', 'is_active', 'is_stale', 'updated_at'])
                ->with(['destination:id,name', 'category:id,name'])
                ->whereNull('merged_into_attraction_id')
                ->when($like, fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('canonical_name', 'like', $like)))
                ->when($filters['category'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
                ->when($filters['destination'] ?? null, fn ($query, $id) => $query->where('destination_id', $id))
                ->when($filters['verification'] ?? null, fn ($query, $status) => $query->where('verification_status', $status))
                ->when($filters['readiness'] ?? null, fn ($query, $state) => $query->where('readiness_status', $state))
                ->latest('id')
                ->paginate(25)
                ->withQueryString();
            $categories = AttractionCategory::orderBy('name')->get(['id', 'name']);
        }

        return view('admin.places.index', [
            'view' => $view,
            'records' => $records,
            'filters' => $filters,
            'categories' => $categories,
            'verificationStates' => Attraction::query()->whereNotNull('verification_status')->distinct()->orderBy('verification_status')->pluck('verification_status'),
            'counts' => [
                'attractions' => Attraction::whereNull('merged_into_attraction_id')->count(),
                'sources' => Place::count(),
            ],
        ]);
    }

    public function show(Request $request, Attraction $attraction, PlanningReadinessService $readiness): View
    {
        $attraction->load(['destination:id,name', 'category:id,name']);

        return $this->modalView($request, 'admin.places.partials.details', [
            'place' => $attraction,
            'readiness' => $readiness->check($attraction),
        ], $attraction->name, 'admin.places.index');
    }

    public function edit(Request $request, Attraction $attraction): View
    {
        Gate::authorize('update', $attraction);
        $attraction->load('destination:id,name');

        return $this->modalView($request, 'admin.places.partials.form', [
            'place' => $attraction,
            'categories' => AttractionCategory::orderBy('name')->get(['id', 'name', 'is_active']),
        ], 'Edit '.$attraction->name, 'admin.places.index', 'lg');
    }
}
