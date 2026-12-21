<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TrekkingPackageRequest;
use App\Models\AdminActivityLog;
use App\Models\TrekkingRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Package metadata is edited here. Stages and stored trail geometry keep coming from
 * catalog:import-treks (curated routes) or catalog:import-trek-references (web references) and are
 * shown read-only. Imported references are reviewed here: source, day-wise data and missing fields,
 * then verified and published. Fields an administrator edits or verifies are locked against re-imports.
 */
class TrekkingPackageController extends Controller
{
    use RendersAdminModals;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:published,draft'],
            'source' => ['nullable', 'in:curated,web_reference,manual'],
            'review' => ['nullable', 'in:unverified,verified,source_changed'],
        ]);

        $treks = TrekkingRoute::query()
            ->withCount('stages')
            ->withMax('stages', 'day_number')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['difficulty'] ?? null, fn ($query, $difficulty) => $query->where('difficulty', $difficulty))
            ->when($filters['region'] ?? null, fn ($query, $region) => $query->where('region', $region))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'published'))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('source_type', $source))
            ->when($filters['review'] ?? null, fn ($query, $review) => match ($review) {
                'verified' => $query->where('readiness_status', 'verified'),
                'source_changed' => $query->where('import_status', 'source_changed'),
                default => $query->where('readiness_status', '!=', 'verified'),
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.trekking.index', [
            'treks' => $treks,
            'filters' => $filters,
            'difficulties' => TrekkingRoute::whereNotNull('difficulty')->distinct()->orderBy('difficulty')->pluck('difficulty'),
            'regions' => TrekkingRoute::whereNotNull('region')->distinct()->orderBy('region')->pluck('region'),
            'pendingReview' => TrekkingRoute::where('source_type', 'web_reference')->where('readiness_status', '!=', 'verified')->count(),
        ]);
    }

    public function show(Request $request, TrekkingRoute $trek): View
    {
        $trek->load(['destination:id,name', 'linkedRoute:id,name,slug', 'verifiedBy:id,name']);
        // Stage geometry can be large; only whether a stored trail exists is needed here.
        $stages = $trek->stages()
            ->select(['id', 'trekking_route_id', 'stage_order', 'day_number', 'travel_mode', 'from_name', 'to_name', 'distance_km', 'walking_duration_minutes', 'elevation_gain_m', 'elevation_loss_m', 'max_altitude_m', 'overnight_altitude_m', 'from_latitude', 'from_longitude', 'to_latitude', 'to_longitude', 'geometry_source', 'source_name', 'title', 'description', 'activity', 'accommodation', 'meals'])
            ->selectRaw('geometry_json IS NOT NULL AS has_geometry')
            ->get();
        $trek->setRelation('stages', $stages);

        return $this->modalView($request, 'admin.trekking.partials.details', [
            'trek' => $trek, 'stages' => $stages, 'missing' => $trek->missingFields(), 'blockers' => $trek->publicationBlockers(),
        ], $trek->name, 'admin.trekking-packages.index', 'lg');
    }

    public function create(Request $request): View
    {
        return $this->modalView($request, 'admin.trekking.partials.form', ['trek' => null, 'curatedRoutes' => $this->curatedRoutes()], 'Add trekking package', 'admin.trekking-packages.index', 'lg');
    }

    public function edit(Request $request, TrekkingRoute $trek): View
    {
        return $this->modalView($request, 'admin.trekking.partials.form', ['trek' => $trek, 'curatedRoutes' => $this->curatedRoutes($trek)], 'Edit '.$trek->name, 'admin.trekking-packages.index', 'lg');
    }

    public function store(TrekkingPackageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $base = Str::slug($data['name']) ?: 'trek';
        $slug = $base;
        for ($suffix = 2; TrekkingRoute::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        $trek = TrekkingRoute::create($data + ['slug' => $slug, 'readiness_status' => 'draft', 'source_type' => 'manual']);
        $this->log($request, 'trekking.package.created', $trek, 'Created trekking package '.$trek->name, null, $trek->only(array_keys($data)));

        return back()->with('status', 'Trekking package created. Stages are added with the trek import command.');
    }

    public function update(TrekkingPackageRequest $request, TrekkingRoute $trek): RedirectResponse
    {
        $data = $request->validated();
        if ($data['is_active'] && ! $trek->is_active && ($blockers = $trek->publicationBlockers())) {
            throw ValidationException::withMessages(['is_active' => 'Not published: '.implode('; ', $blockers).'.']);
        }
        $before = $trek->only(array_keys($data));
        $trek->fill($data);
        // Edited package fields are confirmed by an administrator, so later imports keep them.
        $edited = array_values(array_intersect(array_keys($trek->getDirty()), TrekkingRoute::REVIEWABLE_FIELDS));
        if ($edited !== [] && $trek->source_type === 'web_reference') {
            $trek->verified_fields = array_values(array_unique(array_merge($trek->verified_fields ?? [], $edited)));
        }
        $trek->save();
        $this->log($request, 'trekking.package.updated', $trek, 'Updated trekking package '.$trek->name, $before, $trek->only(array_keys($data)));

        return back()->with('status', 'Trekking package updated.'.($edited && $trek->source_type === 'web_reference' ? ' Edited fields are kept on future imports.' : ''));
    }

    /** Verify an imported package (confirming its current values) or return it to review. */
    public function verify(Request $request, TrekkingRoute $trek): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:verify,unverify']]);
        $before = $trek->only(['readiness_status', 'last_verified_at', 'verified_by_user_id', 'is_active']);
        if ($data['decision'] === 'verify') {
            if ($trek->stages()->doesntExist()) {
                return back()->withErrors(['verify' => 'A package without day-wise stages cannot be verified.']);
            }
            $confirmed = array_values(array_filter(TrekkingRoute::REVIEWABLE_FIELDS, fn ($field) => filled($trek->{$field})));
            $trek->forceFill([
                'readiness_status' => 'verified', 'last_verified_at' => today(), 'verified_by_user_id' => $request->user()->id,
                'verified_fields' => array_values(array_unique(array_merge($trek->verified_fields ?? [], $confirmed))),
                'import_status' => $trek->import_status === 'source_changed' ? 'reviewed' : $trek->import_status,
            ])->save();
            $message = 'Package verified. Its current values are kept on future imports.';
        } else {
            // Unverified packages cannot stay public.
            $trek->forceFill(['readiness_status' => 'imported', 'verified_by_user_id' => null,
                'is_active' => $trek->source_type === 'web_reference' ? false : $trek->is_active])->save();
            $message = 'Package returned to review.'.($trek->source_type === 'web_reference' ? ' It is unpublished until verified again.' : '');
        }
        $this->log($request, 'trekking.package.'.$data['decision'].'d', $trek, ucfirst($data['decision']).' trekking package '.$trek->name,
            $before, $trek->only(array_keys($before)));

        return back()->with('status', $message);
    }

    /** Publish or unpublish. Publishing needs day-wise stages with placed stops (and verification for imports). */
    public function publish(Request $request, TrekkingRoute $trek): RedirectResponse
    {
        $data = $request->validate(['published' => ['required', 'boolean']]);
        $publish = (bool) $data['published'];
        if ($publish && ($blockers = $trek->publicationBlockers())) {
            return back()->withErrors(['publish' => 'Not published: '.implode('; ', $blockers).'.']);
        }
        $before = ['is_active' => $trek->is_active];
        DB::transaction(fn () => $trek->forceFill(['is_active' => $publish])->save());
        $this->log($request, $publish ? 'trekking.package.published' : 'trekking.package.unpublished', $trek,
            ($publish ? 'Published' : 'Unpublished').' trekking package '.$trek->name, $before, ['is_active' => $publish]);

        return back()->with('status', $publish ? 'Package published on the trek pages.' : 'Package unpublished.');
    }

    private function curatedRoutes(?TrekkingRoute $except = null)
    {
        return TrekkingRoute::where('source_type', 'curated')->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->orderBy('name')->pluck('name', 'id');
    }

    private function log(Request $request, string $action, TrekkingRoute $trek, string $description, ?array $before, array $after): void
    {
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => TrekkingRoute::class,
            'entity_id' => $trek->id,
            'description' => $description,
            'old_values' => $before,
            'new_values' => $after,
            'created_at' => now(),
        ]);
    }
}
