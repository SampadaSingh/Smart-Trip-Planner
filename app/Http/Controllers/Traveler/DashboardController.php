<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\Recommendations\TripRecommendationService;
use App\Services\TravelerDashboard;
use App\Services\TripCovers;
use App\Services\TripLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const COMING_UP = 5;

    public function __invoke(Request $request, TripRecommendationService $recommendations, TravelerDashboard $dashboard, TripCovers $covers): View
    {
        Gate::authorize('viewAny', Trip::class);
        $user = $request->user();
        $trips = $user->trips();
        $current = (clone $trips)->inState(TripLifecycle::CURRENT)->with(['destinations', 'primaryDestination', 'trekkingRoute'])->orderBy('end_date')->get();
        $upcoming = (clone $trips)->inState(TripLifecycle::UPCOMING)->with(['destinations', 'primaryDestination', 'trekkingRoute'])->orderBy('start_date')->orderBy('id')->get();
        $next = $current->first() ?? $upcoming->first();
        $comingUp = $current->concat($upcoming)->reject(fn (Trip $trip) => $trip->is($next))->take(self::COMING_UP)->values();

        return view('traveler.dashboard', [
            'today' => CarbonImmutable::now(TripLifecycle::DEFAULT_TIMEZONE),
            'next' => $next === null ? null : $dashboard->day($next),
            'comingUp' => $comingUp,
            'covers' => $covers->for($comingUp->concat(array_filter([$next]))),
            'draftTrips' => (clone $trips)->inState(TripLifecycle::DRAFT)->latest('updated_at')->limit(5)->get(),
            'overlap' => $dashboard->overlap($current->concat($upcoming)),
            'outstanding' => $dashboard->outstanding($user),
            'savedPlaceCount' => $user->savedPlaces()->count(),
            'savedItems' => $dashboard->saved($user, 5),
            'recommendations' => $recommendations->forUser($user),
        ]);
    }
}
