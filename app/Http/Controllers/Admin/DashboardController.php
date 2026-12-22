<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use App\Services\Admin\SystemStatusService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(SystemStatusService $status): View
    {
        $provinces = Destination::whereNotNull('province')->distinct()->count('province');
        $published = TrekkingRoute::where('is_active', true)->count();

        return view('admin.dashboard', [
            'metrics' => [
                ['key' => 'total-users', 'label' => 'Total Users', 'value' => User::count(), 'note' => number_format(User::where('is_active', true)->count()).' active accounts', 'icon' => 'users', 'tone' => 'green', 'route' => 'admin.users.index'],
                ['key' => 'destinations', 'label' => 'Total Destinations', 'value' => Destination::count(), 'note' => $provinces ? 'Across '.$provinces.' '.str('province')->plural($provinces) : 'Cities, towns and regions', 'icon' => 'map-pin', 'tone' => 'blue', 'route' => 'admin.destinations.index'],
                ['key' => 'attractions', 'label' => 'Places & Attractions', 'value' => Attraction::whereNull('merged_into_attraction_id')->count(), 'note' => 'Curated catalog records', 'icon' => 'landmark', 'tone' => 'yellow', 'route' => 'admin.places.index'],
                ['key' => 'trekking-packages', 'label' => 'Trekking Packages', 'value' => TrekkingRoute::count(), 'note' => number_format($published).' published', 'icon' => 'mountain', 'tone' => 'coral', 'route' => 'admin.trekking-packages.index'],
                ['key' => 'travel-packages', 'label' => 'Travel Packages', 'value' => TravelPackage::count(), 'note' => number_format(TravelPackage::visible()->count()).' published', 'icon' => 'route', 'tone' => 'green', 'route' => 'admin.travel-packages.index'],
            ],
            'recentUsers' => User::latest('id')->limit(5)->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']),
            'recentTrips' => Trip::with(['user:id,name', 'primaryDestination:id,name', 'destinations:id,name'])
                ->latest('id')->limit(5)
                ->get(['id', 'user_id', 'destination_id', 'title', 'trip_type', 'status', 'start_date', 'end_date', 'created_at']),
            'systemStatus' => [
                'database' => $status->database(),
                'queue' => $status->queue(),
                'cache' => $status->cache(),
            ],
        ]);
    }
}
