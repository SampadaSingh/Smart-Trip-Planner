<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use App\Services\Admin\SystemStatusService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(SystemStatusService $status): View
    {
        $migrations = $status->migrations();
        $failed = $status->failedJobs(0);

        return view('admin.dashboard', [
            'metrics' => [
                ['key' => 'total-users', 'label' => 'Registered accounts', 'value' => User::count(), 'note' => 'All roles'],
                ['key' => 'active-travelers', 'label' => 'Active travelers', 'value' => User::where('role', 'traveler')->where('is_active', true)->count(), 'note' => 'Traveler role, active'],
                ['key' => 'total-trips', 'label' => 'Trips', 'value' => Trip::count(), 'note' => 'Excludes deleted trips'],
                ['key' => 'destinations', 'label' => 'Destinations', 'value' => Destination::count(), 'note' => 'Cities, towns, regions'],
                ['key' => 'attractions', 'label' => 'Places & attractions', 'value' => Attraction::whereNull('merged_into_attraction_id')->count(), 'note' => 'Curated catalog records'],
                ['key' => 'trekking-packages', 'label' => 'Trekking packages', 'value' => TrekkingRoute::count(), 'note' => TrekkingRoute::where('is_active', true)->count().' published'],
            ],
            'recentUsers' => User::latest('id')->limit(6)->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']),
            'recentTrips' => Trip::with('user:id,name')->latest('id')->limit(6)->get(['id', 'user_id', 'title', 'trip_type', 'status', 'start_date', 'end_date', 'created_at']),
            'systemStatus' => [
                'database' => $status->database(),
                'pending_migrations' => count($migrations['pending']),
                'migrations_ok' => $migrations['ok'],
                'failed_jobs' => $failed['available'] ? $failed['count'] : null,
                'queue' => $status->queue(),
            ],
        ]);
    }
}
