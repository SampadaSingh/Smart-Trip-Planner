<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Http\Requests\Traveler\TripDraftRequest;
use App\Http\Requests\Traveler\TripStopsRequest;
use App\Models\GenerationRun;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Services\Planning\ItineraryInput;
use App\Services\Planning\TrekPlanner;
use App\Services\TripDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TripController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Trip::class);

        $trips = $request->user()->trips()->withTrashed()->with(['destinations:id,name,province', 'trekkingRoute:id,name,slug,region,difficulty,max_altitude_m,route_type'])
            ->latest('updated_at')->paginate(15);
        // The itinerary each card opens: the active version, else the newest draft.
        $versions = DB::table('itinerary_versions')->whereIn('trip_id', $trips->getCollection()->modelKeys())->whereIn('status', ['active', 'draft'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")->orderByDesc('id')
            ->get(['id', 'trip_id', 'status', 'total_estimated_cost', 'currency'])->groupBy('trip_id')->map->first();

        return view('traveler.trips.index', ['trips' => $trips, 'versions' => $versions]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Trip::class);
        $defaults = $request->user()->preferences;
        $trip = new Trip(['timezone' => 'Asia/Kathmandu', 'trip_type' => 'city', 'traveler_count' => 1,
            'budget_currency' => 'NPR', 'budget_flexibility' => 'flexible',
            'travel_pace' => $defaults?->default_travel_pace ?? 'balanced', 'route_type' => 'open',
            'daily_start_time' => '08:00', 'daily_end_time' => '18:00']);

        return view('traveler.trips.edit', $this->formData($trip) + [
            'prefill' => $this->prefill($request),
            'preference' => $defaults?->indoor_outdoor_preference ?? 'mixed',
            'selectedInterests' => $request->user()->defaultInterests->mapWithKeys(fn ($tag) => [$tag->id => $tag->pivot->weight])->all(),
            'selectedModes' => $defaults?->defaultTransportMode?->isSupported() ? [$defaults->default_transport_mode_id] : [],
        ]);
    }

    public function store(TripDraftRequest $request, TripDraftService $service)
    {
        $trip = $service->create($request->user(), $request->validated());

        return redirect()->route('traveler.trips.show', $trip)->with('status',
            $request->boolean('guided_create') ? 'Trip created. Review it, then generate your itinerary.' : 'Trip draft created. Account defaults were copied into this trip.');
    }

    public function show(Request $request, Trip $trip, TripDraftService $service)
    {
        Gate::authorize('view', $trip);
        $trip->load(['destinations', 'primaryDestination', 'interests', 'transportModes', 'trekkingRoute.stages']);
        $selection = $service->selection($trip);
        if ($request->expectsJson()) {
            return response()->json($selection);
        }

        $itineraryStorageReady = Schema::hasTable('generation_runs');
        $days = DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->orderBy('date')->get();

        $setupIssues = [];
        if ($trip->isTrekking()) {
            $route = $trip->trekkingRoute;
            $available = (int) $trip->start_date->diffInDays($trip->end_date) + 1 - $days->where('is_rest_day', true)->count();
            if ($route === null || ! $route->is_active) {
                $setupIssues[] = 'Choose a trekking or hiking route in trip settings.';
            } elseif ($available < $route->dayCount()) {
                $setupIssues[] = "{$route->name} takes {$route->dayCount()} days; extend the trip or remove rest days.";
            }
            if ($trip->start_date->diffInDays($trip->end_date) >= TrekPlanner::MAX_DAYS) {
                $setupIssues[] = 'Shorten the trip to '.TrekPlanner::MAX_DAYS.' calendar days or fewer for a trek plan.';
            }
        } else {
            if ($trip->destinations->isEmpty() && $trip->primaryDestination === null) {
                $setupIssues[] = 'Choose a destination.';
            }
            foreach (app(ItineraryInput::class)->destinationsWithoutPlaces($trip) as $name) {
                $setupIssues[] = "We have no places to visit listed for {$name} yet, so a plan cannot be made. Choose another destination.";
            }
            if ($trip->start_latitude === null || $trip->start_longitude === null) {
                $setupIssues[] = 'Search and select a starting location.';
            }
            if ($trip->route_type !== 'return_to_start' && filled($trip->end_location_text)
                && ($trip->end_latitude === null || $trip->end_longitude === null)) {
                $setupIssues[] = 'Search and select the named end location, or leave it blank.';
            }
            if ($trip->budget_amount === null) {
                $setupIssues[] = 'Enter a total trip budget.';
            }
            $planningMode = $trip->transportModes->firstWhere('id', $trip->primary_transport_mode_id)
                ?? ($trip->transportModes->count() === 1 ? $trip->transportModes->first() : null);
            if (! $planningMode?->isSupported()) {
                $setupIssues[] = 'Choose a supported transport mode for itinerary planning.';
            }
            if (! in_array($trip->trip_type, ['city', 'intercity'], true)) {
                $setupIssues[] = 'Choose a city or intercity trip for road itinerary generation.';
            }
            if ($trip->start_date->diffInDays($trip->end_date) >= config('planner.max_days')) {
                $setupIssues[] = 'Shorten the trip to '.config('planner.max_days').' calendar days or fewer for generation.';
            }
            $planningDays = (int) $trip->start_date->diffInDays($trip->end_date) + 1 - $days->where('is_rest_day', true)->count();
            if ($planningDays < max(1, $trip->destinations->count())) {
                $setupIssues[] = 'Allow at least one planning day per destination.';
            }
        }

        return view('traveler.trips.show', compact('trip', 'selection', 'itineraryStorageReady', 'setupIssues') + [
            'generation' => $itineraryStorageReady ? GenerationRun::where('trip_id', $trip->id)->latest('id')->first(['id', 'input_revision', 'status']) : null,
            'activeItinerary' => $itineraryStorageReady ? DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('status', 'active')->first(['id', 'version_number']) : null,
            'days' => $days,
            'preference' => DB::table('trip_preferences')->where('trip_id', $trip->id)->first(),
        ]);
    }

    public function edit(Trip $trip)
    {
        Gate::authorize('update', $trip);

        return view('traveler.trips.edit', $this->formData($trip) + [
            'preference' => DB::table('trip_preferences')->where('trip_id', $trip->id)->value('indoor_outdoor_preference') ?? 'mixed',
            'selectedInterests' => $trip->interests->mapWithKeys(fn ($tag) => [$tag->id => $tag->pivot->importance_weight])->all(),
            'selectedModes' => $trip->transportModes->modelKeys(),
        ]);
    }

    /** Starting values from the home page trip form. Anything invalid is dropped rather than reported. */
    private function prefill(Request $request): array
    {
        return Validator::make($request->query(), [
            'destination_id' => ['integer', Rule::exists('destinations', 'id')->where('is_active', true)],
            'start_date' => ['date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['date_format:Y-m-d', 'after_or_equal:start_date'],
            'traveler_count' => ['integer', 'between:1,100'],
        ])->valid();
    }

    private function formData(Trip $trip): array
    {
        $days = $trip->exists ? DB::table('trip_day_availabilities')->where('trip_id', $trip->id)->orderBy('date')->get()->map(fn ($day) => (array) $day)->all() : [];

        return [
            'trip' => $trip, 'days' => $days,
            'interests' => InterestTag::where('is_active', true)->orderBy('name')->get(),
            'trekRoutes' => TrekkingRoute::where('is_active', true)->orderBy('route_type')->orderBy('name')->get(['id', 'name', 'route_type', 'typical_days']),
            'modes' => TransportMode::supported()->withExists(['rates as has_reviewed_rate' => fn ($query) => $query->where('is_active', true)->whereNotNull('verified_at')])->orderBy('name')->get(),
            'selectedDestinations' => $trip->exists ? ($trip->destinations->modelKeys() ?: array_filter([$trip->destination_id])) : [],
        ];
    }

    public function update(TripDraftRequest $request, Trip $trip, TripDraftService $service)
    {
        $service->update($request->user(), $trip, $request->validated());

        return redirect()->route('traveler.trips.show', $trip)->with('status', 'Trip settings saved.');
    }

    public function stops(TripStopsRequest $request, Trip $trip, TripDraftService $service)
    {
        $updated = $service->stops($request->user(), $trip, $request->validated());

        return $request->expectsJson() ? response()->json($service->selection($updated)) : redirect()->route('traveler.trips.show', $trip)->with('status', 'Stops saved.');
    }

    public function duplicate(Request $request, Trip $trip, TripDraftService $service)
    {
        Gate::authorize('view', $trip);
        $copy = $service->duplicate($request->user(), $trip);

        return redirect()->route('traveler.trips.edit', $copy)->with('status', 'Trip copied. Set the new dates, then generate its itinerary.');
    }

    public function destroy(Request $request, Trip $trip, TripDraftService $service)
    {
        Gate::authorize('delete', $trip);
        $data = $request->validate(['input_revision' => ['required', 'integer', 'min:1'], 'user_id' => ['prohibited']]);
        $service->archive($request->user(), $trip, $data['input_revision']);

        return redirect()->route('traveler.trips.index')->with('status', 'Draft archived. Its settings and stops are preserved.');
    }

    public function restore(Request $request, Trip $trip, TripDraftService $service)
    {
        Gate::authorize('restore', $trip);
        $data = $request->validate(['input_revision' => ['required', 'integer', 'min:1'], 'user_id' => ['prohibited']]);
        $service->archive($request->user(), $trip, $data['input_revision'], true);

        return redirect()->route('traveler.trips.show', $trip)->with('status', 'Draft restored.');
    }
}
