<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $trips = $request->user()->trips();

        return view('traveler.dashboard', [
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
        ]);
    }
}
