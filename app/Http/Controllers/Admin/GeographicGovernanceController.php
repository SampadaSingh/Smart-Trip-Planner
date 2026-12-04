<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\DataQualityAudit;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\PlaceAlias;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceMedia;
use App\Models\PlaceReviewTask;
use App\Services\Geographic\DataQualityAuditService;
use App\Services\Geographic\DataQualityScoreService;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\NepalCatalogImportService;
use App\Services\Geographic\PlaceMatchingService;
use App\Services\Geographic\PlaceMergeSplitService;
use App\Services\Geographic\PlaceNameNormalizer;
use App\Services\Geographic\SourcePrecedenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class GeographicGovernanceController extends Controller
{
    public function quality(DataQualityAuditService $auditor)
    {
        $report = $auditor->run(false);
        $history = DataQualityAudit::latest('id')->limit(10)->get();

        return view('admin.geographic.quality', compact('report', 'history'));
    }

    public function runQualityAudit(
        Request $request,
        DataQualityAuditService $auditor,
        DataQualityScoreService $scores,
        PlaceMatchingService $matcher
    ) {
        $counts = $scores->recomputeAll();
        $dups = $matcher->scanAndRecordCandidates(true);
        $report = $auditor->run(true, $request->user());

        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.quality.audit_run',
            'entity_type' => DataQualityAudit::class,
            'entity_id' => $report['audit_id'],
            'description' => sprintf('Recomputed %d destinations, %d attractions; detected %d duplicate candidate pairs.', $counts['destinations'], $counts['attractions'], $dups['candidates_found']),
            'metadata' => ['severity_totals' => $report['severity_totals']],
            'created_at' => now(),
        ]);

        return back()->with('status', sprintf('Quality audit saved (#%d). Scores refreshed and %d duplicate candidate(s) scanned.', $report['audit_id'], $dups['candidates_found']));
    }

    public function exportQualityReport(DataQualityAuditService $auditor): Response
    {
        $report = $auditor->run(false);

        return response(
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            200,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="nepal-geographic-quality-audit-'.now()->format('Ymd-His').'.json"',
            ]
        );
    }

    public function downloadImportErrors(OsmImportRun $run, NepalCatalogImportService $pipeline): Response
    {
        $csv = $pipeline->exportErrorReportCsv($run);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="import-run-'.$run->id.'-errors.csv"',
        ]);
    }

    public function reviews(Request $request)
    {
        $status = $request->input('status', 'pending');
        $tasks = PlaceReviewTask::with('resolvedBy')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('task_type'), fn ($q) => $q->where('task_type', $request->string('task_type')->toString()))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $attractionIds = $tasks->getCollection()->where('entity_type', 'attraction')->pluck('entity_id')->unique()->all();
        $destinationIds = $tasks->getCollection()->where('entity_type', 'destination')->pluck('entity_id')->unique()->all();
        $attractionsById = Attraction::whereIn('id', $attractionIds)->get()->keyBy('id');
        $destinationsById = Destination::whereIn('id', $destinationIds)->get()->keyBy('id');

        $staleAttractions = Attraction::with(['destination', 'category'])
            ->where(fn ($q) => $q->where('is_stale', true)->orWhere('readiness_status', 'stale'))
            ->whereNull('merged_into_attraction_id')
            ->orderByDesc('stale_detected_at')
            ->limit(50)
            ->get();

        return view('admin.geographic.reviews', compact('tasks', 'attractionsById', 'destinationsById', 'staleAttractions', 'status'));
    }

    public function resolveReview(
        Request $request,
        PlaceReviewTask $task,
        SourcePrecedenceService $precedence,
        DataQualityScoreService $scores,
        GeographicCatalogService $catalog
    ) {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['approve_proposed', 'keep_current', 'dismiss', 'reject_record'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $decision = match ($data['resolution']) {
            'approve_proposed' => 'approved',
            'keep_current' => 'rejected',
            'dismiss' => 'dismissed',
            'reject_record' => 'rejected',
        };

        $precedence->resolveReviewTask($task, $decision, $request->user(), $data['notes'] ?? null);

        $entity = $task->entity_type === 'destination'
            ? Destination::find($task->entity_id)
            : Attraction::find($task->entity_id);

        if ($data['resolution'] === 'keep_current' && $entity && filled($task->field_name)) {
            $precedence->recordCuratedProvenance($entity, [$task->field_name], $request->user(), $data['notes'] ?? 'Kept current curated value');
            if ($entity instanceof Attraction) {
                $entity->curated_fields = array_values(array_unique(array_merge($entity->curated_fields ?? [], [$task->field_name])));
                $entity->save();
            }
        }

        if ($data['resolution'] === 'reject_record' && $entity instanceof Attraction) {
            $entity->forceFill([
                'readiness_status' => 'rejected',
                'is_active' => false,
                'verification_status' => 'unverified',
                'rejected_reason' => $data['notes'] ?? 'Rejected from review queue',
                'last_human_reviewed_at' => now(),
                'reviewed_by_user_id' => $request->user()->id,
            ])->save();
        }

        if ($entity instanceof Attraction) {
            $scores->refreshAttraction($entity);
        } elseif ($entity instanceof Destination) {
            $scores->refreshDestination($entity);
        }
        $catalog->invalidate();

        return back()->with('status', 'Review task #'.$task->id.' resolved ('.$data['resolution'].').');
    }

    public function bulkApproveAttractions(
        Request $request,
        DataQualityScoreService $scores,
        GeographicCatalogService $catalog
    ) {
        $data = $request->validate([
            'attraction_ids' => ['required', 'array', 'min:1', 'max:100'],
            'attraction_ids.*' => ['integer', 'exists:attractions,id'],
            'target_state' => ['nullable', Rule::in(['verified', 'published'])],
        ]);
        $targetState = $data['target_state'] ?? 'verified';

        $attractions = Attraction::with(['destination', 'category', 'tags', 'media', 'aliases', 'provenances', 'weeklyHours', 'dateExceptions'])
            ->whereIn('id', $data['attraction_ids'])
            ->get();

        $failures = [];
        foreach ($attractions as $attraction) {
            Gate::authorize('update', $attraction);
            $evaluation = $scores->evaluateAttraction($attraction);
            if (! $evaluation['passes_safe_bulk_approval']) {
                $failures[] = sprintf(
                    '#%d %s (score %d%%; blockers: %s)',
                    $attraction->id,
                    $attraction->name,
                    (int) $evaluation['score'],
                    implode(', ', $evaluation['bulk_approval_blockers'])
                );
            }
        }

        if ($failures !== []) {
            return back()->withErrors([
                'bulk' => 'Bulk approval rejected because one or more selected attractions do not meet safe criteria: '.implode(' | ', $failures),
            ]);
        }

        DB::transaction(function () use ($attractions, $targetState, $request, $scores): void {
            foreach ($attractions as $attraction) {
                $before = $attraction->only(['verification_status', 'readiness_status', 'last_verified_at', 'is_active']);
                $attraction->forceFill([
                    'verification_status' => 'verified',
                    'readiness_status' => $targetState,
                    'is_active' => $targetState === 'published' ? true : $attraction->is_active,
                    'is_stale' => false,
                    'stale_detected_at' => null,
                    'stale_reason' => null,
                    'last_verified_at' => today(),
                    'last_human_reviewed_at' => now(),
                    'reviewed_by_user_id' => $request->user()->id,
                ])->save();
                $scores->refreshAttraction($attraction->fresh());
                AdminActivityLog::create([
                    'admin_user_id' => $request->user()->id,
                    'action' => 'geographic.attraction.bulk_approved',
                    'entity_type' => Attraction::class,
                    'entity_id' => $attraction->id,
                    'description' => 'Bulk approved to '.$targetState,
                    'old_values' => $before,
                    'new_values' => $attraction->fresh()->only(array_keys($before)),
                    'created_at' => now(),
                ]);
            }
        });
        $catalog->invalidate();

        return back()->with('status', count($attractions).' attraction(s) verified cleanly after passing all safety checks.');
    }

    public function updateAttractionStatus(
        Request $request,
        Attraction $attraction,
        DataQualityScoreService $scores,
        GeographicCatalogService $catalog
    ) {
        Gate::authorize('update', $attraction);
        $data = $request->validate([
            'readiness_status' => ['required', Rule::in(Attraction::READINESS_STATES)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['readiness_status'] === 'rejected' && ! filled($data['reason'] ?? null)) {
            throw ValidationException::withMessages([
                'reason' => 'Provide a rejection reason when rejecting a place.',
            ]);
        }

        $before = $attraction->only(['readiness_status', 'verification_status', 'is_active', 'is_stale', 'rejected_reason', 'stale_reason']);
        $updates = [
            'readiness_status' => $data['readiness_status'],
            'last_human_reviewed_at' => now(),
            'reviewed_by_user_id' => $request->user()->id,
        ];
        if (in_array($data['readiness_status'], ['verified', 'published'], true)) {
            $updates['verification_status'] = 'verified';
            $updates['last_verified_at'] = today();
            $updates['is_stale'] = false;
            $updates['stale_detected_at'] = null;
            $updates['stale_reason'] = null;
            if ($data['readiness_status'] === 'published') {
                $updates['is_active'] = true;
            }
        } elseif ($data['readiness_status'] === 'rejected') {
            $updates['rejected_reason'] = $data['reason'];
            $updates['is_active'] = false;
            $updates['verification_status'] = 'unverified';
        } elseif ($data['readiness_status'] === 'archived') {
            $updates['is_active'] = false;
        } elseif ($data['readiness_status'] === 'stale') {
            $updates['is_stale'] = true;
            $updates['stale_detected_at'] = now();
            $updates['stale_reason'] = $data['reason'] ?? 'Marked stale by administrator';
        }

        $attraction->fill($updates)->save();
        $scores->refreshAttraction($attraction->fresh());
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.attraction.status_changed',
            'entity_type' => Attraction::class,
            'entity_id' => $attraction->id,
            'description' => 'Readiness status changed to '.$data['readiness_status'].(! empty($data['reason']) ? ': '.$data['reason'] : ''),
            'old_values' => $before,
            'new_values' => $attraction->fresh()->only(array_keys($before)),
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Attraction lifecycle state updated to '.$data['readiness_status'].'.');
    }

    public function duplicates(Request $request)
    {
        $status = $request->input('status', 'pending');
        $candidates = PlaceDuplicateCandidate::with('reviewedBy')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('match_score')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $attrIds = $candidates->getCollection()
            ->flatMap(fn ($c) => array_filter([
                $c->left_type === 'attraction' ? $c->left_id : null,
                $c->right_type === 'attraction' ? $c->right_id : null,
            ]))->unique()->all();
        $destIds = $candidates->getCollection()
            ->flatMap(fn ($c) => array_filter([
                $c->left_type === 'destination' ? $c->left_id : null,
                $c->right_type === 'destination' ? $c->right_id : null,
            ]))->unique()->all();
        $attractions = Attraction::with(['destination', 'category'])->whereIn('id', $attrIds)->get()->keyBy('id');
        $destinations = Destination::whereIn('id', $destIds)->get()->keyBy('id');

        return view('admin.geographic.duplicates', compact('candidates', 'attractions', 'destinations', 'status'));
    }

    public function scanDuplicates(Request $request, PlaceMatchingService $matcher)
    {
        $result = $matcher->scanAndRecordCandidates(true);

        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.duplicates.scanned',
            'entity_type' => PlaceDuplicateCandidate::class,
            'entity_id' => 0,
            'description' => sprintf('Scanned %d destinations and %d attractions; %d candidate pair(s) recorded.', $result['scanned_destinations'], $result['scanned_attractions'], $result['candidates_found']),
            'created_at' => now(),
        ]);

        return back()->with('status', sprintf('Duplicate scan complete: %d candidate pair(s) found.', $result['candidates_found']));
    }

    public function showDuplicate(PlaceDuplicateCandidate $candidate)
    {
        if ($candidate->left_type === 'attraction') {
            $left = Attraction::with(['destination', 'category', 'aliases', 'media', 'provenances'])->findOrFail($candidate->left_id);
            $right = Attraction::with(['destination', 'category', 'aliases', 'media', 'provenances'])->findOrFail($candidate->right_id);
        } else {
            $left = Destination::with(['parent', 'aliases', 'provenances'])->findOrFail($candidate->left_id);
            $right = Destination::with(['parent', 'aliases', 'provenances'])->findOrFail($candidate->right_id);
        }

        return view('admin.geographic.duplicate-show', compact('candidate', 'left', 'right'));
    }

    public function mergeDuplicate(
        Request $request,
        PlaceDuplicateCandidate $candidate,
        PlaceMergeSplitService $mergeSplit,
        GeographicCatalogService $catalog
    ) {
        $data = $request->validate([
            'primary_id' => ['required', 'integer', Rule::in([$candidate->left_id, $candidate->right_id])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $primaryId = (int) $data['primary_id'];
        $secondaryId = $primaryId === $candidate->left_id ? $candidate->right_id : $candidate->left_id;

        if ($candidate->left_type === 'attraction') {
            $primary = Attraction::findOrFail($primaryId);
            $secondary = Attraction::findOrFail($secondaryId);
            Gate::authorize('update', $primary);
            Gate::authorize('update', $secondary);
            $mergeSplit->mergeAttractions($primary, $secondary, [], $request->user(), $data['reason'] ?? null);
        } else {
            $primary = Destination::findOrFail($primaryId);
            $secondary = Destination::findOrFail($secondaryId);
            $mergeSplit->mergeDestinations($primary, $secondary, $request->user(), $data['reason'] ?? null);
        }
        $catalog->invalidate();

        return redirect()->route('admin.geographic.duplicates.index')
            ->with('status', 'Merged #'.$secondaryId.' into canonical record #'.$primaryId.' while preserving references and aliases.');
    }

    public function dismissDuplicate(
        Request $request,
        PlaceDuplicateCandidate $candidate,
        DataQualityScoreService $scores
    ) {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $candidate->update([
            'status' => 'dismissed',
            'reviewed_by_user_id' => $request->user()->id,
            'reviewed_at' => now(),
            'resolution_notes' => $data['reason'] ?? 'Confirmed separate physical entities by administrator.',
        ]);

        if ($candidate->left_type === 'attraction') {
            foreach ([$candidate->left_id, $candidate->right_id] as $id) {
                if ($a = Attraction::find($id)) {
                    $scores->refreshAttraction($a);
                }
            }
        }
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.duplicate.dismissed',
            'entity_type' => PlaceDuplicateCandidate::class,
            'entity_id' => $candidate->id,
            'description' => 'Marked duplicate candidate as separate entities: '.($data['reason'] ?? 'confirmed distinct'),
            'created_at' => now(),
        ]);

        return redirect()->route('admin.geographic.duplicates.index')
            ->with('status', 'Candidate #'.$candidate->id.' marked as separate entities.');
    }

    public function splitAttraction(
        Request $request,
        Attraction $attraction,
        PlaceMergeSplitService $mergeSplit,
        GeographicCatalogService $catalog
    ) {
        Gate::authorize('update', $attraction);
        $data = $request->validate([
            'child_attraction_id' => ['nullable', 'integer', 'exists:attractions,id'],
            'name' => ['required_without:child_attraction_id', 'nullable', 'string', 'max:180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'category_id' => ['nullable', 'integer', 'exists:attraction_categories,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $child = ! empty($data['child_attraction_id']) ? Attraction::findOrFail($data['child_attraction_id']) : null;
        $result = $mergeSplit->splitAttraction(
            $attraction,
            [
                'name' => $data['name'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'category_id' => $data['category_id'] ?? null,
            ],
            $request->user(),
            $child,
            $data['reason'] ?? null
        );
        $catalog->invalidate();

        return redirect()->route('admin.geographic.attractions.edit', $result['split'])
            ->with('status', 'Split record #'.$result['split']->id.' created/restored as an independent attraction.');
    }

    public function storeAlias(
        Request $request,
        Attraction $attraction,
        PlaceNameNormalizer $normalizer,
        GeographicCatalogService $catalog
    ) {
        Gate::authorize('update', $attraction);
        $data = $request->validate([
            'alias' => ['required', 'string', 'max:180'],
            'locale' => ['nullable', 'string', 'max:16'],
            'alias_type' => ['required', Rule::in(PlaceAlias::ALIAS_TYPES)],
            'source_provider' => ['nullable', 'string', 'max:40'],
        ]);

        $normalized = $normalizer->normalizeForComparison($data['alias']);
        PlaceAlias::firstOrCreate([
            'entity_type' => 'attraction',
            'entity_id' => $attraction->id,
            'normalized_alias' => $normalized,
            'alias_type' => $data['alias_type'],
        ], [
            'alias' => trim($data['alias']),
            'transliteration_key' => $normalizer->transliterationKey($data['alias']),
            'locale' => $data['locale'] ?? null,
            'source_provider' => $data['source_provider'] ?? 'human_review',
            'is_preferred' => $data['alias_type'] === 'official',
            'is_reviewed' => true,
        ]);
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.attraction.alias_added',
            'entity_type' => Attraction::class,
            'entity_id' => $attraction->id,
            'description' => 'Added alias "'.$data['alias'].'" ('.$data['alias_type'].')',
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Alias added and indexed for search.');
    }

    public function destroyAlias(Request $request, Attraction $attraction, PlaceAlias $alias, GeographicCatalogService $catalog)
    {
        Gate::authorize('update', $attraction);
        abort_unless($alias->entity_type === 'attraction' && (int) $alias->entity_id === (int) $attraction->id, 404);
        $aliasName = $alias->alias;
        $alias->delete();
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.attraction.alias_removed',
            'entity_type' => Attraction::class,
            'entity_id' => $attraction->id,
            'description' => 'Removed alias "'.$aliasName.'"',
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Alias removed.');
    }

    public function storeMedia(
        Request $request,
        Attraction $attraction,
        DataQualityScoreService $scores,
        GeographicCatalogService $catalog
    ) {
        Gate::authorize('update', $attraction);
        $data = $request->validate([
            'source_url' => ['required', 'url:http,https', 'max:1000'],
            'license' => ['required', 'string', 'max:100'],
            'creator_name' => ['required', 'string', 'max:255'],
            'provider' => ['required', 'string', 'max:50'],
            'provider_id' => ['nullable', 'string', 'max:150'],
            'attribution_text' => ['nullable', 'string', 'max:500'],
            'local_thumbnail_path' => ['nullable', 'string', 'max:500'],
            'caption' => ['nullable', 'string', 'max:500'],
            'retrieved_at' => ['nullable', 'date'],
            'local_storage_permitted' => ['sometimes', 'boolean'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['local_thumbnail_path']) && ! $request->boolean('local_storage_permitted')) {
            throw ValidationException::withMessages([
                'local_thumbnail_path' => 'Confirm license permission (local_storage_permitted) before storing a local thumbnail path.',
            ]);
        }

        if ($request->boolean('is_primary')) {
            PlaceMedia::where('attraction_id', $attraction->id)->update(['is_primary' => false]);
        }

        $attribution = filled($data['attribution_text'] ?? null)
            ? $data['attribution_text']
            : sprintf('%s (%s · %s)', $data['creator_name'], $data['license'], $data['provider']);

        $media = PlaceMedia::create([
            'attraction_id' => $attraction->id,
            'media_type' => 'photo',
            'provider' => $data['provider'],
            'provider_id' => $data['provider_id'] ?? null,
            'source_url' => $data['source_url'],
            'local_thumbnail_path' => $request->boolean('local_storage_permitted') ? ($data['local_thumbnail_path'] ?? null) : null,
            'local_storage_permitted' => $request->boolean('local_storage_permitted'),
            'license' => $data['license'],
            'creator_name' => $data['creator_name'],
            'attribution_text' => $attribution,
            'caption' => $data['caption'] ?? null,
            'retrieved_at' => $data['retrieved_at'] ?? now(),
            'verified_at' => today(),
            'verified_by_user_id' => $request->user()->id,
            'is_primary' => $request->boolean('is_primary') || ! PlaceMedia::where('attraction_id', $attraction->id)->exists(),
            'is_active' => true,
        ]);

        $scores->refreshAttraction($attraction->fresh(['destination', 'category', 'tags', 'media', 'aliases', 'provenances', 'weeklyHours', 'dateExceptions']));
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.attraction.media_added',
            'entity_type' => Attraction::class,
            'entity_id' => $attraction->id,
            'description' => 'Added attributed media #'.$media->id.' ('.$media->license.' by '.$media->creator_name.')',
            'new_values' => $media->only(['provider', 'source_url', 'license', 'creator_name']),
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Attributed media added cleanly.');
    }

    public function destroyMedia(
        Request $request,
        Attraction $attraction,
        PlaceMedia $media,
        DataQualityScoreService $scores,
        GeographicCatalogService $catalog
    ) {
        Gate::authorize('update', $attraction);
        abort_unless((int) $media->attraction_id === (int) $attraction->id, 404);
        $mediaId = $media->id;
        $media->delete();
        $scores->refreshAttraction($attraction->fresh());
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => 'geographic.attraction.media_removed',
            'entity_type' => Attraction::class,
            'entity_id' => $attraction->id,
            'description' => 'Removed media #'.$mediaId,
            'created_at' => now(),
        ]);
        $catalog->invalidate();

        return back()->with('status', 'Media record removed.');
    }
}
