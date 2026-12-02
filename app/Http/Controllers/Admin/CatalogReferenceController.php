<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Geographic\CatalogReferenceRequest;
use App\Models\Destination;
use App\Models\TransportMode;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Planning\ReferenceCatalogService;
use Illuminate\Support\Facades\Gate;

class CatalogReferenceController extends Controller
{
    public function index(string $kind)
    {
        $class = ReferenceCatalogService::model($kind);
        Gate::authorize('viewAny', $class);
        $query = $class::query();
        if ($kind === 'transport-rates') {
            $query->with(['mode', 'destination']);
        }

        return view('admin.geographic.references', ['kind' => $kind, 'records' => $query->orderByDesc('id')->paginate(25)]);
    }

    public function create(string $kind)
    {
        return $this->editor($kind);
    }

    public function edit(string $kind, int $reference)
    {
        return $this->editor($kind, $reference);
    }

    private function editor(string $kind, ?int $id = null)
    {
        $class = ReferenceCatalogService::model($kind);
        $record = $id ? $class::findOrFail($id) : null;
        Gate::authorize($record ? 'update' : 'create', $record ?? $class);

        return view('admin.geographic.reference-edit', ['kind' => $kind, 'record' => $record,
            'modes' => $kind === 'transport-rates' ? TransportMode::orderBy('name')->get() : collect(),
            'destinations' => $kind === 'transport-rates' ? Destination::orderBy('name')->get() : collect(),
            'profiles' => config('geographic.osrm.profiles', []), 'currencies' => config('travel.currencies')]);
    }

    public function store(CatalogReferenceRequest $request, ReferenceCatalogService $references, GeographicCatalogService $catalog)
    {
        $saved = $references->save($request->kind(), $request->record(), $request->validated(), $request->user());
        $catalog->invalidate();

        return redirect()->route('admin.geographic.references.edit', ['kind' => $request->kind(), 'reference' => $saved->id])->with('status', 'Reference saved. Existing relationships were retained.');
    }
}
