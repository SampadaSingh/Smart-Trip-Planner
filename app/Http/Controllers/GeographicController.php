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
use App\Models\PlaceCategory;
use App\Services\Geographic\DistanceMatrixService;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\NearbyPlacesService;
use App\Services\Geographic\PlaceSearchService;
use App\Services\Geographic\RoutingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GeographicController extends Controller
{
    public function explore(ExploreRequest $request, GeographicCatalogService $catalog, PlaceSearchService $sources): View
    {
        $sourceCatalog = $request->input('catalog', 'sources') === 'sources';
        $places = ($sourceCatalog ? $sources->query($request->validated()) : $catalog->query($request->validated()))
            ->orderBy('name')->orderBy('id')->simplePaginate(config('geographic.page_size', 25))->withQueryString();

        return view('geographic.planner', [
            'places' => $places,
            'sourceCatalog' => $sourceCatalog,
            'initialPlaces' => $places->getCollection()->map(fn ($place) => $sourceCatalog ? $sources->serialize($place) : $catalog->serialize($place))->values()->all(),
            'destinations' => Destination::where('is_active', true)->orderBy('name')->get(),
            'categories' => $sourceCatalog ? PlaceCategory::orderBy('name')->get() : AttractionCategory::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function show(Attraction $attraction, Request $request): View
    {
        $attraction->load(['destination', 'category']);
        abort_unless(($attraction->is_active && $attraction->destination?->is_active) || ($request->user()?->is_active && $request->user()?->hasRole('admin')), 404);
        $saved = $request->user() && DB::table('saved_places')->where('user_id', $request->user()->id)->where('attraction_id', $attraction->id)->exists();

        return view('geographic.show', ['place' => $attraction, 'saved' => $saved]);
    }

    public function search(PlaceSearchRequest $request, GeographicCatalogService $catalog): JsonResponse
    {
        $places = $catalog->query($request->validated())->orderBy('name')->orderBy('id')->paginate(config('geographic.page_size', 25));
        $destinations = Destination::where('is_active', true)
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.addcslashes($request->string('q')->toString(), '%_\\').'%'))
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

    public function detail(Attraction $attraction, Request $request, GeographicCatalogService $catalog): JsonResponse
    {
        $attraction->load(['category', 'destination']);
        abort_unless(($attraction->is_active && $attraction->destination?->is_active) || ($request->user()?->is_active && $request->user()?->hasRole('admin')), 404);

        return response()->json(['data' => $catalog->serialize($attraction)]);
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

    public function save(Attraction $attraction, Request $request)
    {
        Gate::authorize('save', $attraction);
        DB::table('saved_places')->insertOrIgnore(['user_id' => $request->user()->id, 'attraction_id' => $attraction->id, 'created_at' => now()]);

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('status', 'Place saved.');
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
        $places = Attraction::query()->with(['destination', 'category'])->whereIn('id', DB::table('saved_places')->select('attraction_id')->where('user_id', $request->user()->id))->orderBy('name')->paginate(25);

        return view('geographic.saved', compact('places'));
    }
}
