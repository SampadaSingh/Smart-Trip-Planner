<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\Recommendations\TripRecommendationService;
use App\Services\TripLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, TripRecommendationService $recommendations): View
    {
        Gate::authorize('viewAny', Trip::class);
        $trips = $request->user()->trips();

        return view('traveler.dashboard', [
            'draftTrips' => (clone $trips)->inState(TripLifecycle::DRAFT)->latest('updated_at')->limit(5)->get(),
            'upcomingTrips' => (clone $trips)->inState(TripLifecycle::UPCOMING)->orderBy('start_date')->limit(3)->get(),
            'ongoingTrips' => (clone $trips)->inState(TripLifecycle::CURRENT)->orderBy('end_date')->limit(1)->get(),
            'recentTrips' => (clone $trips)->whereNull('archived_at')
                ->latest('updated_at')
                ->limit(3)
                ->get(),
            'tripCount' => (clone $trips)->whereNull('archived_at')->count(),
            'savedPlaceCount' => $request->user()->savedPlaces()->count(),
            'recommendations' => $recommendations->forUser($request->user()),
        ]);
    }
}
