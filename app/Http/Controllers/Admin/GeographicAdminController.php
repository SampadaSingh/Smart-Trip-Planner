<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Geographic\DestinationRequest;
use App\Http\Requests\Geographic\ImportPlacesRequest;
use App\Http\Requests\Geographic\UpdateAttractionRequest;
use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\DataQualityAudit;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\OsmImportRun;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceReviewTask;
use App\Services\Geographic\DataQualityScoreService;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\NepalBoundaryValidator;
use App\Services\Geographic\OpenStreetMapImportService;
use App\Services\Planning\AttractionPlanningService;
use App\Services\Planning\OpeningHoursService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class GeographicAdminController extends Controller
{
    public function index(Request $request, PlanningReadinessService $readiness)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'review' => ['nullable', 'in:incomplete,duplicates,stale,rejected'],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'readiness_status' => ['nullable', 'string', 'max:40'],
        ]);

        $places = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])
            ->whereNull('merged_into_attraction_id')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($q) => $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('canonical_name', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->when($filters['destination_id'] ?? null, fn ($query, $id) => $query->where('destination_id', $id))
            ->when($filters['readiness_status'] ?? null, fn ($query, $status) => $query->where('readiness_status', $status))
            ->when(($filters['review'] ?? '') === 'incomplete', fn ($query) => $query->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude')->orWhereNull('category_id')->orWhere('hours_status', '!=', 'reviewed')->orWhereNull('entrance_fee')->orWhereNull('estimated_visit_minutes')->orWhere('verification_status', '!=', 'verified')->orWhere('osm_snapshot->missing_name', true)))
            ->when(($filters['review'] ?? '') === 'duplicates', fn ($query) => $query->whereIn('name', DB::table('attractions')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')))
            ->when(($filters['review'] ?? '') === 'stale', fn ($query) => $query->where('is_stale', true))
            ->when(($filters['review'] ?? '') === 'rejected', fn ($query) => $query->where('readiness_status', 'rejected'))
            ->orderBy('id', 'desc')
            ->paginate(25)
            ->withQueryString();

        return view('admin.geographic.index', [
            'readinessById' => $places->getCollection()->mapWithKeys(fn ($place) => [$place->id => $readiness->check($place)]),
            'places' => $places,
            // Thousands of OSM towns and villages: search and page instead of rendering every edit form.
            'destinations' => Destination::with('parent')
                ->when($request->filled('destination_q'), fn ($query) => $query->where('name', 'like', '%'.addcslashes((string) $request->input('destination_q'), '%_\\').'%'))
                ->orderByRaw("CASE destination_type WHEN 'city' THEN 0 WHEN 'town' THEN 1 WHEN 'village' THEN 3 ELSE 2 END")
                ->orderBy('name')->paginate(20, ['*'], 'destinations_page')->withQueryString(),
            'runs' => OsmImportRun::latest('id')->paginate(15, ['*'], 'imports_page')->withQueryString(),
            'categories' => config('geographic.categories', []),
            'governanceStats' => [
                'pending_reviews' => PlaceReviewTask::where('status', 'pending')->count(),
                'pending_duplicates' => PlaceDuplicateCandidate::where('status', 'pending')->count(),
                'stale_attractions' => Attraction::where('is_stale', true)->whereNull('merged_into_attraction_id')->count(),
                'latest_audit' => DataQualityAudit::latest('id')->first(),
            ],
        ]);
    }

    public function store(ImportPlacesRequest $request, OpenStreetMapImportService $imports)
    {
        $input = $request->validated();
        $options = ['scope_type' => $input['scope_type'], 'destination_id' => $input['destination_id'], 'categories' => $input['categories'], 'operation' => $input['operation']];
        foreach (match ($input['scope_type']) {
            'city' => ['city'], 'bbox' => ['bbox'], 'area' => ['area_id'], default => ['lat', 'lng', 'radius']
        } as $key) {
            $options[$key] = $input[$key];
        }
        try {
            $scope = $imports->prepare($options);
            if ($request->boolean('dry_run')) {
                return back()->with('status', 'Dry run complete; no places were written.')->with('import_preview', $imports->preview($scope));
            }
            $run = $imports->start($scope, $request->user(), true);

            return back()->with('status', 'Import #'.$run->id.' queued. Keep a queue worker running to process it.');
        } catch (GeographicException|\InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['import' => $exception->getMessage()]);
        }
    }

    public function status(OsmImportRun $run)
    {
        return response()->json($run->only(['id', 'status', 'counters', 'error', 'attempts', 'heartbeat_at', 'started_at', 'finished_at', 'duration_ms']));
    }

    public function retry(OsmImportRun $run, Request $request, OpenStreetMapImportService $imports)
    {
        abort_unless(in_array($run->status, ['failed', 'partial'], true), 409, 'Only failed or partial imports can be retried.');
        abort_if(($run->scope['source'] ?? null) === 'trek_reference', 409, 'Trek reference imports are re-run with php artisan catalog:import-trek-references.');
        try {
            $newRun = $imports->start($run->scope, $request->user(), true);

            return back()->with('status', 'Retry queued as import #'.$newRun->id.'. The original history was retained.');
        } catch (GeographicException|\InvalidArgumentException $exception) {
            return back()->withErrors(['import' => $exception->getMessage()]);
        }
    }

    public function edit(
        Attraction $attraction,
        PlanningReadinessService $readiness,
        OpeningHoursService $hours,
        DataQualityScoreService $scores,
        NepalBoundaryValidator $boundary,
        Request $request
    ) {
        Gate::authorize('update', $attraction);

        $attraction->load(['tags', 'weeklyHours', 'dateExceptions', 'aliases', 'provenances', 'media', 'reviewedBy', 'mergedInto']);
        $request->validate(['availability_date' => ['nullable', 'date_format:Y-m-d']]);
        $availabilityDate = $request->input('availability_date') ?: today()->toDateString();
        [$weekly, $exceptions] = $hours->rows($attraction);

        $scoreReport = $scores->evaluateAttraction($attraction);
        $boundaryStatus = ($attraction->latitude !== null && $attraction->longitude !== null)
            ? $boundary->inspect((float) $attraction->latitude, (float) $attraction->longitude)
            : null;
        $activityLogs = AdminActivityLog::with('admin')
            ->where('entity_type', Attraction::class)
            ->where('entity_id', $attraction->id)
            ->latest('id')
            ->limit(25)
            ->get();
        $mergedChildren = Attraction::where('merged_into_attraction_id', $attraction->id)->get(['id', 'name', 'slug', 'osm_type', 'osm_id']);

        return view('admin.geographic.edit', [
            'availabilityDate' => $availabilityDate,
            'availability' => $hours->forDate($attraction, $availabilityDate),
            'readiness' => $readiness->check($attraction),
            'scoreReport' => $scoreReport,
            'boundaryStatus' => $boundaryStatus,
            'activityLogs' => $activityLogs,
            'mergedChildren' => $mergedChildren,
            'weeklyRows' => $weekly,
            'exceptionRows' => $exceptions,
            'interestTags' => InterestTag::orderBy('name')->get(),
            'place' => $attraction,
            'categories' => AttractionCategory::orderBy('name')->get(),
        ]);
    }

    public function update(UpdateAttractionRequest $request, Attraction $attraction, GeographicCatalogService $catalog, AttractionPlanningService $planning)
    {
        $planning->update($attraction, $request->validated(), $request->user());
        $catalog->invalidate();

        return back()->with('status', 'Place updated. Your edited fields are protected during synchronization.');
    }

    public function storeDestination(DestinationRequest $request, GeographicCatalogService $catalog, DataQualityScoreService $scores)
    {
        $data = collect($request->validated())->except(['confirm_outside_nepal'])->all();
        $base = Str::slug($data['name']) ?: 'destination';
        $slug = $base;
        for ($suffix = 2; Destination::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }
        $data['slug'] = $slug;
        $data['country_code'] = strtoupper($data['country_code']);
        $data['last_human_reviewed_at'] = now();
        $data['reviewed_by_user_id'] = $request->user()->id;

        $destination = Destination::create($data);
        $scores->refreshDestination($destination);
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.destination.created',
            'entity_type' => Destination::class,
            'entity_id' => $destination->id,
            'description' => 'Created destination '.$destination->name,
            'new_values' => $destination->only(['name', 'destination_type', 'country_code', 'latitude', 'longitude', 'status', 'is_active']),
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Destination created. It is now available for imports.');
    }

    public function updateDestination(DestinationRequest $request, Destination $destination, GeographicCatalogService $catalog, DataQualityScoreService $scores)
    {
        $data = collect($request->validated())->except(['confirm_outside_nepal'])->all();
        $data['country_code'] = strtoupper($data['country_code']);
        $data['last_human_reviewed_at'] = now();
        $data['reviewed_by_user_id'] = $request->user()->id;
        $before = $destination->only(array_keys($data));

        $destination->update($data);
        $scores->refreshDestination($destination->fresh());
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.destination.updated',
            'entity_type' => Destination::class,
            'entity_id' => $destination->id,
            'description' => 'Updated destination '.$destination->name,
            'old_values' => $before,
            'new_values' => $destination->fresh()->only(array_keys($before)),
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Destination updated.');
    }
}
