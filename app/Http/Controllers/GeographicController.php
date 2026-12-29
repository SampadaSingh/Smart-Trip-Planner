<?php

namespace App\Http\Controllers;

use App\Http\Requests\Geographic\BoundsRequest;
use App\Http\Requests\Geographic\ExploreRequest;
use App\Http\Requests\Geographic\GeocodingRequest;
use App\Http\Requests\Geographic\NearbyPlacesRequest;
use App\Http\Requests\Geographic\PlaceSearchRequest;
use App\Http\Requests\Geographic\RoutingRequest;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\GenerationRun;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Services\Geographic\DistanceMatrixService;
use App\Services\Geographic\FactBackedDescriptionService;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\NearbyPlacesService;
use App\Services\Geographic\PlaceNameNormalizer;
use App\Services\Geographic\PlaceSearchService;
use App\Services\Geographic\RouteOptimizationService;
use App\Services\Geographic\RoutePreviewService;
use App\Services\Geographic\RoutingService;
use App\Services\Geographic\SourcePlacePromotionService;
use App\Services\Geographic\SourcePlaceSummary;
use App\Services\Planning\OpeningHoursService;
use App\Services\Planning\PlanningReadinessService;
use App\Services\TripDraftService;
use App\Services\TripLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GeographicController extends Controller
{
    public function explore(ExploreRequest $request, GeographicCatalogService $catalog, PlaceSearchService $sources): View
    {
        $selectedTrip = null;
        if ($request->filled('trip_id')) {
            $selectedTrip = Trip::findOrFail($request->integer('trip_id'));
            Gate::authorize('update', $selectedTrip);
        }
        $draftTrips = $request->user()?->is_active && $request->user()?->hasRole('traveler')
            ? $request->user()->trips()->inState(...TripLifecycle::EDITABLE)->latest('updated_at')->get(['id', 'title']) : collect();
        $tripSelection = $selectedTrip ? app(TripDraftService::class)->selection($selectedTrip) : null;
        $editableItinerary = $selectedTrip && Schema::hasTable('generation_runs')
            ? DB::table('itinerary_versions as version')
                ->join('generation_runs as run', 'run.result_version_id', '=', 'version.id')
                ->where('version.trip_id', $selectedTrip->id)->where('run.input_revision', $selectedTrip->input_revision)
                ->where('run.status', GenerationRun::COMPLETED)->whereIn('version.status', ['active', 'draft'])
                ->select('version.*')->orderByDesc('version.id')->first() : null;
        $activeItinerary = $selectedTrip && Schema::hasTable('itinerary_versions')
            ? DB::table('itinerary_versions')->where('trip_id', $selectedTrip->id)->where('status', 'active')->value('id') : null;
        $itineraryDays = $editableItinerary ? DB::table('itinerary_days')->where('itinerary_version_id', $editableItinerary->id)->orderBy('day_number')->get() : collect();
        $generationHead = $selectedTrip && Schema::hasTable('generation_runs')
            ? DB::table('generation_runs')->where('trip_id', $selectedTrip->id)->max('id') : null;
        $sourceCatalog = $request->input('catalog', 'attractions') === 'sources';
        $filters = $request->validated();
        if ($selectedTrip && ! $request->filled('destination_id')) {
            $filters['destination_id'] = $selectedTrip->destinations()->value('destinations.id') ?? $selectedTrip->destination_id;
            $request->merge(['destination_id' => $filters['destination_id']]);
        }
        // A destination without listed attractions still has places on the map to browse.
        $fallbackFor = ! $sourceCatalog && ! empty($filters['destination_id']) && empty($filters['category_id'])
            && ! $catalog->query(['destination_id' => $filters['destination_id']])
                ->where(fn ($query) => $query->where('data_source', '!=', SourcePlacePromotionService::TRAVELLER_SOURCE)->orWhere('verification_status', 'verified'))
                ->exists()
                ? Destination::find($filters['destination_id']) : null;
        if ($fallbackFor) {
            $sourceCatalog = true;
            $request->merge(['catalog' => 'sources']);
        }
        $places = ($sourceCatalog
            ? $sources->named($sources->query($filters))->orderBy('name')->orderBy('id')->simplePaginate(config('geographic.page_size', 25))
            : $catalog->searchPaginated($filters, config('geographic.page_size', 25)))
            ->withQueryString();

        return view('geographic.planner', [
            'selectedTrip' => $selectedTrip, 'draftTrips' => $draftTrips, 'tripSelection' => $tripSelection,
            'editableItinerary' => $editableItinerary, 'activeItinerary' => $activeItinerary, 'itineraryDays' => $itineraryDays, 'generationHead' => $generationHead,
            'places' => $places,
            'sourceCatalog' => $sourceCatalog,
            'fallbackFor' => $fallbackFor,
            'initialPlaces' => $places->getCollection()->map(fn ($place) => $sourceCatalog ? $sources->serialize($place) : $catalog->serialize($place))->values()->all(),
            'categories' => $sourceCatalog ? PlaceCategory::orderBy('name')->get() : AttractionCategory::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function show(Attraction $attraction, Request $request, PlanningReadinessService $readiness, OpeningHoursService $hours, FactBackedDescriptionService $descriptions): View
    {
        $attraction->load(['destination', 'category', 'media', 'aliases']);
        abort_unless(($attraction->is_active && $attraction->destination?->is_active) || ($request->user()?->is_active && $request->user()?->hasRole('admin')), 404);
        $saved = $request->user() && DB::table('saved_places')->where('user_id', $request->user()->id)->where('attraction_id', $attraction->id)->exists();

        $request->validate(['availability_date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->input('availability_date') ?: today()->toDateString();

        return view('geographic.show', [
            'place' => $attraction,
            'saved' => $saved,
            'readiness' => $readiness->check($attraction),
            'availabilityDate' => $date,
            'availability' => $hours->forDate($attraction, $date),
            'factSummary' => ! filled($attraction->description) ? $descriptions->composeAttractionSummary($attraction) : null,
        ]);
    }

    public function search(PlaceSearchRequest $request, GeographicCatalogService $catalog, PlaceNameNormalizer $normalizer): JsonResponse
    {
        $places = $catalog->searchPaginated($request->validated(), config('geographic.page_size', 25));
        $term = $request->filled('q') ? $request->string('q')->toString() : null;
        // Only suggest destinations for typed text: the catalog holds thousands of towns and villages.
        $destinations = $term === null ? collect() : Destination::where('is_active', true)
            ->when($term, function ($query) use ($term, $normalizer): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $norm = '%'.addcslashes($normalizer->normalize($term), '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('canonical_name', 'like', $like)->orWhere('normalized_name', 'like', $norm));
            })
            ->orderByRaw("CASE destination_type WHEN 'city' THEN 0 WHEN 'town' THEN 1 WHEN 'village' THEN 3 ELSE 2 END")
            ->orderBy('name')->limit(10)->get(['id', 'name', 'latitude', 'longitude']);

        return response()->json(['data' => $places->getCollection()->map(fn (Attraction $place) => $catalog->serialize($place)), 'destinations' => $destinations, 'meta' => ['current_page' => $places->currentPage(), 'last_page' => $places->lastPage(), 'total' => $places->total()]]);
    }

    public function bounds(BoundsRequest $request, GeographicCatalogService $catalog): JsonResponse
    {
        return response()->json($catalog->bounds($request->validated()));
    }

    public function nearby(NearbyPlacesRequest $request, NearbyPlacesService $nearby, GeographicCatalogService $catalog): JsonResponse
    {
        $input = $request->validated();
        $result = $nearby->search((float) $input['latitude'], (float) $input['longitude'], (int) $input['radius'], $input);

        return response()->json(['data' => collect($result['data'])->map(fn (Attraction $place) => $catalog->serialize($place)), 'truncated' => $result['truncated'], 'distance_type' => 'great_circle']);
    }

    public function detail(Attraction $attraction, Request $request, GeographicCatalogService $catalog, PlanningReadinessService $readiness): JsonResponse
    {
        $attraction->load(['category', 'destination', 'media', 'aliases']);
        abort_unless(($attraction->is_active && $attraction->destination?->is_active) || ($request->user()?->is_active && $request->user()?->hasRole('admin')), 404);

        return response()->json(['data' => $catalog->serialize($attraction), 'planning_readiness' => $readiness->check($attraction)]);
    }

    public function geocode(GeocodingRequest $request, GeocodingService $service): JsonResponse
    {
        return response()->json(['data' => $service->search($request->validated('q'), 'np')]);
    }

    public function reverse(GeocodingRequest $request, GeocodingService $service): JsonResponse
    {
        return response()->json(['data' => $service->reverse((float) $request->validated('latitude'), (float) $request->validated('longitude'))]);
    }

    public function route(RoutingRequest $request, RoutingService $service): JsonResponse
    {
        return response()->json(['data' => $service->route($request->validated('points'), $request->validated('profile'))]);
    }

    public function matrix(RoutingRequest $request, DistanceMatrixService $service): JsonResponse
    {
        return response()->json(['data' => $service->matrix($request->validated('points'), $request->validated('profile'))]);
    }

    public function segments(RoutingRequest $request, RoutePreviewService $service): JsonResponse
    {
        return response()->json(['data' => $service->segments($request->validated('points'), $request->validated('profile'))]);
    }

    public function optimizeRoute(RoutingRequest $request, RouteOptimizationService $service): JsonResponse
    {
        return response()->json(['data' => $service->optimize($request->validated('points'), $request->validated('profile'), $request->boolean('free_ends'))]);
    }

    public function save(Attraction $attraction, Request $request)
    {
        Gate::authorize('save', $attraction);
        DB::table('saved_places')->insertOrIgnore(['user_id' => $request->user()->id, 'attraction_id' => $attraction->id, 'created_at' => now()]);

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('status', 'Place saved.');
    }

    /** A traveller picks a map place: it becomes an unreviewed attraction, so it can be saved or added to a trip. */
    public function select(Place $place, Request $request, SourcePlacePromotionService $promoter, GeographicCatalogService $catalog, PlaceNameNormalizer $names): JsonResponse
    {
        $input = $request->validate(['destination_id' => ['nullable', 'integer'], 'save' => ['nullable', 'boolean']]);
        $attraction = $place->attraction();
        if (! $attraction) {
            $category = SourcePlacePromotionService::SELECTABLE[$place->category?->slug] ?? null;
            $name = trim((string) $place->displayName());
            $destination = $this->destinationFor($place, $input['destination_id'] ?? null);
            if (! $category || $place->is_stale || $place->merged_into_place_id || $names->isSyntheticFallbackName($place->name) || ! $destination) {
                throw ValidationException::withMessages(['place' => 'This place cannot be added to a trip.']);
            }
            $attraction = $promoter->promote($place, ['destination_id' => $destination->id, 'name' => $name,
                'category_id' => AttractionCategory::where('slug', $category)->value('id')], null, [
                    'data_source' => SourcePlacePromotionService::TRAVELLER_SOURCE, 'readiness_status' => 'needs_review',
                    'quality_score' => 30, 'local_name' => $place->name_ne,
                    'description' => (new SourcePlaceSummary)->describe($place, $destination),
                ]);
            $catalog->invalidate();
        }
        if (! $request->user()->can('save', $attraction)) {
            throw ValidationException::withMessages(['place' => 'This place is not available right now.']);
        }
        if ($request->boolean('save')) {
            DB::table('saved_places')->insertOrIgnore(['user_id' => $request->user()->id, 'attraction_id' => $attraction->id, 'created_at' => now()]);
        }

        return response()->json(['data' => $catalog->serialize($attraction->load(['destination', 'category', 'media']))]);
    }

    /** The destination being explored if the place is near it, otherwise the closest one. */
    private function destinationFor(Place $place, ?int $preferred): ?Destination
    {
        $lat = (float) $place->latitude;
        $lng = (float) $place->longitude;
        $near = fn () => Destination::where('is_active', true)
            ->whereBetween('latitude', [$lat - 0.11, $lat + 0.11])->whereBetween('longitude', [$lng - 0.13, $lng + 0.13]);

        return ($preferred ? $near()->whereKey($preferred)->first() : null)
            ?? $near()->orderByRaw('(latitude - ?) * (latitude - ?) + (longitude - ?) * (longitude - ?)', [$lat, $lat, $lng, $lng])->first();
    }

    public function unsave(Attraction $attraction, Request $request)
    {
        // A traveler may remove a previously saved record even after it is deactivated.
        abort_unless($request->user()?->is_active && $request->user()?->hasRole('traveler'), 403);
        DB::table('saved_places')->where('user_id', $request->user()->id)->where('attraction_id', $attraction->id)->delete();

        return $request->expectsJson() ? response()->json(['saved' => false]) : back()->with('status', 'Place removed from saved places.');
    }

    public function saved(Request $request): View
    {
        $places = Attraction::query()->with(['destination', 'category', 'media'])->whereIn('id', DB::table('saved_places')->select('attraction_id')->where('user_id', $request->user()->id))->orderBy('name')->paginate(25);

        // Packages are saved in their activity row. One saved before it was unpublished stays listed, so it can be removed.
        $packages = TravelPackage::with('primaryImage')
            ->join('travel_package_activity', 'travel_package_activity.travel_package_id', '=', 'travel_packages.id')
            ->where('travel_package_activity.user_id', $request->user()->id)->whereNotNull('travel_package_activity.saved_at')
            ->orderByDesc('travel_package_activity.saved_at')->get(['travel_packages.*']);

        return view('geographic.saved', compact('places', 'packages'));
    }
}
