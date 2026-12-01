<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Geographic\DestinationRequest;
use App\Http\Requests\Geographic\ImportPlacesRequest;
use App\Http\Requests\Geographic\UpdateAttractionRequest;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OpenStreetMapImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class GeographicAdminController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'review' => ['nullable', 'in:incomplete,duplicates'], 'destination_id' => ['nullable', 'integer', 'exists:destinations,id']]);
        $places = Attraction::with(['destination', 'category'])
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['destination_id'] ?? null, fn ($query, $id) => $query->where('destination_id', $id))
            ->when(($filters['review'] ?? '') === 'incomplete', fn ($query) => $query->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude')->orWhereNull('category_id')->orWhereNull('opening_hours')->orWhere('verification_status', '!=', 'verified')->orWhere('osm_snapshot->missing_name', true)))
            ->when(($filters['review'] ?? '') === 'duplicates', fn ($query) => $query->whereIn('name', DB::table('attractions')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')))
            ->orderBy('id', 'desc')->paginate(25)->withQueryString();

        return view('admin.geographic.index', ['places' => $places, 'destinations' => Destination::orderBy('name')->get(), 'runs' => OsmImportRun::latest('id')->paginate(15, ['*'], 'imports_page')->withQueryString(), 'categories' => config('geographic.categories', [])]);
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
        return response()->json($run->only(['id', 'status', 'counters', 'error', 'attempts', 'heartbeat_at', 'started_at', 'finished_at']));
    }

    public function retry(OsmImportRun $run, Request $request, OpenStreetMapImportService $imports)
    {
        abort_unless(in_array($run->status, ['failed', 'partial'], true), 409, 'Only failed or partial imports can be retried.');
        try {
            $newRun = $imports->start($run->scope, $request->user(), true);

            return back()->with('status', 'Retry queued as import #'.$newRun->id.'. The original history was retained.');
        } catch (GeographicException|\InvalidArgumentException $exception) {
            return back()->withErrors(['import' => $exception->getMessage()]);
        }
    }

    public function edit(Attraction $attraction)
    {
        Gate::authorize('update', $attraction);

        return view('admin.geographic.edit', ['place' => $attraction, 'destinations' => Destination::orderBy('name')->get(), 'categories' => AttractionCategory::orderBy('name')->get()]);
    }

    public function update(UpdateAttractionRequest $request, Attraction $attraction, GeographicCatalogService $catalog)
    {
        DB::transaction(function () use ($request, $attraction) {
            $locked = Attraction::whereKey($attraction->id)->lockForUpdate()->firstOrFail();
            $data = $request->validated();
            if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
                if ((string) ($data['latitude'] ?? '') !== (string) $locked->latitude || (string) ($data['longitude'] ?? '') !== (string) $locked->longitude) {
                    $data['coordinate_source'] = 'administrator';
                }
            }
            $locked->fill($data);
            $locked->curated_fields = array_values(array_unique(array_merge($locked->curated_fields ?? [], array_keys($data))));
            if ($data['verification_status'] === 'verified') {
                $locked->last_verified_at = today();
            }
            $locked->save();
            DB::table('admin_activity_logs')->insert(['admin_user_id' => $request->user()->id, 'action' => 'geographic.attraction.updated', 'entity_type' => Attraction::class, 'entity_id' => $locked->id, 'description' => 'Protected fields updated: '.implode(', ', array_keys($data)), 'created_at' => now()]);
        });
        $catalog->invalidate();

        return back()->with('status', 'Place updated. Your edited fields are protected during synchronization.');
    }

    public function storeDestination(DestinationRequest $request, GeographicCatalogService $catalog)
    {
        $data = $request->validated();
        $base = Str::slug($data['name']) ?: 'destination';
        $slug = $base;
        for ($suffix = 2; Destination::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }
        $data['slug'] = $slug;
        $data['country_code'] = strtoupper($data['country_code']);
        Destination::create($data);
        $catalog->invalidate();

        return back()->with('status', 'Destination created. It is now available for imports.');
    }

    public function updateDestination(DestinationRequest $request, Destination $destination, GeographicCatalogService $catalog)
    {
        $data = $request->validated();
        $data['country_code'] = strtoupper($data['country_code']);
        $destination->update($data);
        $catalog->invalidate();

        return back()->with('status', 'Destination updated.');
    }
}
