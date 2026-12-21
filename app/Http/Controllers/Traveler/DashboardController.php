<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\Recommendations\TripRecommendationService;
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
            'draftTrips' => (clone $trips)->where('status', 'draft')->latest('updated_at')->limit(5)->get(),
            'upcomingTrips' => (clone $trips)
                ->where('status', 'planned')
                ->whereDate('start_date', '>=', today())
                ->orderBy('start_date')
                ->limit(3)
                ->get(),
            'ongoingTrips' => (clone $trips)
                ->where('status', 'ongoing')
                ->orderBy('start_date')
                ->limit(1)
                ->get(),
            'recentTrips' => (clone $trips)
                ->latest('updated_at')
                ->limit(3)
                ->get(),
            'tripCount' => (clone $trips)->count(),
            'savedPlaceCount' => $request->user()->savedPlaces()->count(),
            'recommendations' => $recommendations->forUser($request->user()),
        ]);
    }
}
