<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\DataQualityAudit;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\Place;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceReviewTask;
use App\Models\TransportRouteFare;
use App\Models\TrekkingRoute;
use App\Models\TrekkingStage;
use Illuminate\View\View;

/**
 * Status of existing import and maintenance operations. The only actions offered
 * are the existing CSRF-protected admin routes; no command execution is exposed.
 */
class DataManagementController extends Controller
{
    public function index(): View
    {
        return view('admin.data.index', [
            'catalogCounts' => [
                ['label' => 'Destinations', 'value' => Destination::count()],
                ['label' => 'Curated attractions', 'value' => Attraction::whereNull('merged_into_attraction_id')->count()],
                ['label' => 'OSM source places', 'value' => Place::count()],
                ['label' => 'Trekking routes', 'value' => TrekkingRoute::count()],
                ['label' => 'Trekking stages', 'value' => TrekkingStage::count()],
                ['label' => 'Route fares', 'value' => TransportRouteFare::count()],
            ],
            'governance' => [
                ['label' => 'Pending review tasks', 'value' => PlaceReviewTask::where('status', 'pending')->count(), 'route' => route('admin.geographic.reviews.index')],
                ['label' => 'Pending duplicate candidates', 'value' => PlaceDuplicateCandidate::where('status', 'pending')->count(), 'route' => route('admin.geographic.duplicates.index')],
                ['label' => 'Stale attractions', 'value' => Attraction::where('is_stale', true)->whereNull('merged_into_attraction_id')->count(), 'route' => route('admin.geographic.reviews.index')],
                ['label' => 'Stale source places', 'value' => Place::where('is_stale', true)->count(), 'route' => route('admin.places.index', ['view' => 'sources'])],
            ],
            'runs' => OsmImportRun::with('requestedBy:id,name')->latest('id')->paginate(10),
            'latestAudit' => DataQualityAudit::latest('id')->first(['id', 'scope', 'totals_json', 'summary_json', 'duration_ms', 'created_at']),
            'activity' => AdminActivityLog::with('admin:id,name')->latest('id')->limit(8)->get(['id', 'admin_user_id', 'action', 'description', 'created_at']),
            'commands' => [
                ['name' => 'catalog:import-nepal', 'purpose' => 'Import the Nepal catalog from local extracts'],
                ['name' => 'osm:import-pbf', 'purpose' => 'Import a downloaded OSM PBF extract'],
                ['name' => 'catalog:import-treks', 'purpose' => 'Import trekking routes and stages'],
                ['name' => 'transport:import-dotm', 'purpose' => 'Import published DoTM route fares'],
                ['name' => 'catalog:audit', 'purpose' => 'Run the catalog quality audit'],
                ['name' => 'catalog:detect-duplicates', 'purpose' => 'Record duplicate place candidates'],
                ['name' => 'catalog:recompute-scores', 'purpose' => 'Recompute quality scores'],
            ],
        ]);
    }
}
