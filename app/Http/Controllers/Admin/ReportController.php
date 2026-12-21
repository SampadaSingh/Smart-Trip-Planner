<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Aggregates computed from existing tables only; empty tables render empty states. */
class ReportController extends Controller
{
    public function index(): View
    {
        return view('admin.reports.index', [
            'tripsByStatus' => Trip::query()->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->orderByDesc('total')->get(),
            'tripsByType' => Trip::query()->select('trip_type', DB::raw('COUNT(*) as total'))->groupBy('trip_type')->orderByDesc('total')->get(),
            'usersByRole' => User::query()->select('role', 'is_active', DB::raw('COUNT(*) as total'))->groupBy('role', 'is_active')->orderBy('role')->get(),
            'newUsers' => User::where('created_at', '>=', now()->subDays(30))->count(),
            'newTrips' => Trip::where('created_at', '>=', now()->subDays(30))->count(),
            'popularDestinations' => DB::table('trip_destinations')
                ->join('trips', 'trips.id', '=', 'trip_destinations.trip_id')
                ->join('destinations', 'destinations.id', '=', 'trip_destinations.destination_id')
                ->whereNull('trips.deleted_at')
                ->select('destinations.name', DB::raw('COUNT(DISTINCT trips.id) as total'))
                ->groupBy('destinations.id', 'destinations.name')
                ->orderByDesc('total')->limit(10)->get(),
            'transportUsage' => DB::table('trip_transport_modes')
                ->join('trips', 'trips.id', '=', 'trip_transport_modes.trip_id')
                ->join('transport_modes', 'transport_modes.id', '=', 'trip_transport_modes.transport_mode_id')
                ->whereNull('trips.deleted_at')
                ->select('transport_modes.name', DB::raw('COUNT(DISTINCT trips.id) as total'))
                ->groupBy('transport_modes.id', 'transport_modes.name')
                ->orderByDesc('total')->get(),
            'primaryTransport' => DB::table('trips')
                ->join('transport_modes', 'transport_modes.id', '=', 'trips.primary_transport_mode_id')
                ->whereNull('trips.deleted_at')
                ->select('transport_modes.name', DB::raw('COUNT(*) as total'))
                ->groupBy('transport_modes.id', 'transport_modes.name')
                ->orderByDesc('total')->get(),
        ]);
    }
}
