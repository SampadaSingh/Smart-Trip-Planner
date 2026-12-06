<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use App\Models\DataQualityAudit;
use App\Models\Destination;
use App\Models\Place;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceReviewTask;
use App\Models\User;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Support\Facades\DB;

class DataQualityAuditService
{
    public function __construct(
        private NepalBoundaryValidator $boundary,
        private PlaceNameNormalizer $normalizer,
        private PlanningReadinessService $readiness,
        private DataQualityScoreService $scores,
    ) {}

    public function run(bool $persist = false, ?User $actor = null, string $scope = 'full'): array
    {
        $started = microtime(true);
        $issues = [];

        $addIssue = function (
            string $code,
            string $title,
            string $severity,
            string $entityScope,
            int $count,
            string $suggestedAction,
            array $samples = []
        ) use (&$issues): void {
            if ($count <= 0) {
                return;
            }
            $issues[] = [
                'code' => $code,
                'title' => $title,
                'severity' => $severity,
                'scope' => $entityScope,
                'count' => $count,
                'suggested_action' => $suggestedAction,
                'samples' => array_slice($samples, 0, 15),
            ];
        };

        // 1. Audit Destinations
        $destinations = Destination::orderBy('id')->get();
        $destMissingCoords = [];
        $destOutsideNepal = [];
        $destMissingMeta = [];
        $destUnverified = [];
        $destInconsistentNames = [];
        $destByNormName = [];
        $destByOsm = [];
        $destByWikidata = [];

        foreach ($destinations as $dest) {
            $coordCheck = $this->boundary->validate(
                $dest->latitude !== null ? (float) $dest->latitude : null,
                $dest->longitude !== null ? (float) $dest->longitude : null
            );
            if (! $coordCheck['valid_coordinates']) {
                $destMissingCoords[] = ['id' => $dest->id, 'name' => $dest->name];
            } elseif (! $coordCheck['in_nepal']) {
                $destOutsideNepal[] = ['id' => $dest->id, 'name' => $dest->name, 'detail' => $coordCheck['reason']];
            }
            if (! filled($dest->country_code) || ! filled($dest->slug) || ! filled($dest->description) || ! filled($dest->source_url) || ! filled($dest->province)) {
                $destMissingMeta[] = [
                    'id' => $dest->id,
                    'name' => $dest->name,
                    'missing' => array_values(array_filter([
                        ! filled($dest->country_code) ? 'country_code' : null,
                        ! filled($dest->slug) ? 'slug' : null,
                        ! filled($dest->description) ? 'description' : null,
                        ! filled($dest->source_url) ? 'source_url' : null,
                        ! filled($dest->province) ? 'province' : null,
                    ])),
                ];
            }
            if ($dest->verified_at === null) {
                $destUnverified[] = ['id' => $dest->id, 'name' => $dest->name];
            }
            if ($this->normalizer->hasInconsistentCapitalization($dest->name) || $this->normalizer->isSyntheticFallbackName($dest->name)) {
                $destInconsistentNames[] = ['id' => $dest->id, 'name' => $dest->name];
            }
            $norm = $this->normalizer->transliterationKey($dest->name);
            if ($norm !== '') {
                $destByNormName[$norm][] = $dest;
            }
            if ($dest->osm_type && $dest->osm_id) {
                $destByOsm[$dest->osm_type.':'.$dest->osm_id][] = $dest;
            }
            if (filled($dest->wikidata_id)) {
                $destByWikidata[strtoupper($dest->wikidata_id)][] = $dest;
            }
        }

        $destDupItems = collect($destByNormName)->filter(fn ($group) => count($group) > 1)->flatten(1)
            ->merge(collect($destByOsm)->filter(fn ($group) => count($group) > 1)->flatten(1))
            ->merge(collect($destByWikidata)->filter(fn ($group) => count($group) > 1)->flatten(1))
            ->unique('id');
        $addIssue('destination_duplicates', 'Duplicate or colliding destinations', 'high', 'destinations', $destDupItems->count(), 'Review duplicate candidates and merge or link parent hierarchy.', $destDupItems->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->values()->all());
        $addIssue('destination_missing_coords', 'Destinations missing or invalid coordinates', 'critical', 'destinations', count($destMissingCoords), 'Verify and enter Nepal coordinates via admin destination editor.', $destMissingCoords);
        $addIssue('destination_outside_nepal', 'Destinations with coordinates outside Nepal', 'critical', 'destinations', count($destOutsideNepal), 'Correct destination latitude/longitude inside Nepal boundary.', $destOutsideNepal);
        $addIssue('destination_missing_metadata', 'Destinations missing province, description, slug, country code, or source URL', 'medium', 'destinations', count($destMissingMeta), 'Enrich destination hierarchy, descriptions, and official authority links.', $destMissingMeta);
        $addIssue('destination_unverified', 'Unverified destinations without verification date', 'high', 'destinations', count($destUnverified), 'Verify destination identity, NTB/official references, and set verified_at.', $destUnverified);
        $addIssue('destination_inconsistent_names', 'Destinations with synthetic or inconsistent capitalization', 'low', 'destinations', count($destInconsistentNames), 'Normalize destination canonical name and localized aliases.', $destInconsistentNames);

        // 2. Audit Attractions
        $attractions = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions', 'media'])->orderBy('id')->get();
        $attrMissingCoords = [];
        $attrOutsideNepal = [];
        $attrOrphanDest = [];
        $attrMissingCategory = [];
        $attrMissingDescription = [];
        $attrMissingSourceUrl = [];
        $attrMissingVerificationDate = [];
        $attrMissingVisitorInfo = [];
        $attrUnusableItinerary = [];
        $attrUnreviewedExternal = [];
        $attrStaleOrInactive = [];
        $attrInconsistentNames = [];
        $attrByNormAndDest = [];
        $attrByWikidata = [];
        $attrByGeonames = [];
        $attrBySourceUrl = [];

        foreach ($attractions as $place) {
            $coordCheck = $this->boundary->validate(
                $place->latitude !== null ? (float) $place->latitude : null,
                $place->longitude !== null ? (float) $place->longitude : null
            );
            if (! $coordCheck['valid_coordinates']) {
                $attrMissingCoords[] = ['id' => $place->id, 'name' => $place->name];
            } elseif (! $coordCheck['in_nepal']) {
                $attrOutsideNepal[] = ['id' => $place->id, 'name' => $place->name, 'detail' => $coordCheck['reason']];
            }

            if ($place->destination === null || ! $place->destination->is_active) {
                $attrOrphanDest[] = ['id' => $place->id, 'name' => $place->name, 'destination_id' => $place->destination_id];
            }
            if ($place->category === null || ! $place->category->is_active) {
                $attrMissingCategory[] = ['id' => $place->id, 'name' => $place->name];
            }
            if (! filled($place->description)) {
                $attrMissingDescription[] = ['id' => $place->id, 'name' => $place->name];
            }
            if (! filled($place->source_url) && ! filled($place->source_provider)) {
                $attrMissingSourceUrl[] = ['id' => $place->id, 'name' => $place->name];
            }
            if ($place->last_verified_at === null) {
                $attrMissingVerificationDate[] = ['id' => $place->id, 'name' => $place->name];
            }
            if ($place->hours_status !== 'reviewed'
                || $place->entrance_fee === null
                || ! filled($place->fee_currency)
                || ! filled($place->fee_basis)
                || (! filled($place->phone) && ! filled($place->website) && ! filled($place->email))
                || ! filled($place->accessibility_notes)
                || ! filled($place->visitor_notes)) {
                $attrMissingVisitorInfo[] = [
                    'id' => $place->id,
                    'name' => $place->name,
                    'missing' => array_values(array_filter([
                        $place->hours_status !== 'reviewed' ? 'opening_hours' : null,
                        $place->entrance_fee === null ? 'entrance_fee' : null,
                        ! filled($place->fee_currency) ? 'fee_currency' : null,
                        ! filled($place->fee_basis) ? 'fee_basis' : null,
                        (! filled($place->phone) && ! filled($place->website) && ! filled($place->email)) ? 'contact_details' : null,
                        ! filled($place->accessibility_notes) ? 'accessibility_notes' : null,
                        ! filled($place->visitor_notes) ? 'visitor_notes' : null,
                    ])),
                ];
            }

            $readinessCheck = $this->readiness->check($place);
            if (! $readinessCheck['ready'] || ! $place->isReadyForItinerary()) {
                $attrUnusableItinerary[] = [
                    'id' => $place->id,
                    'name' => $place->name,
                    'readiness_status' => $place->readiness_status,
                    'issues' => array_column($readinessCheck['missing'], 'code'),
                ];
            }

            if (in_array($place->readiness_status, ['imported', 'needs_review'], true) || $place->verification_status !== 'verified') {
                $attrUnreviewedExternal[] = ['id' => $place->id, 'name' => $place->name, 'status' => $place->readiness_status];
            }
            if (! $place->is_active || $place->is_stale || in_array($place->readiness_status, ['stale', 'rejected', 'archived'], true)) {
                $attrStaleOrInactive[] = ['id' => $place->id, 'name' => $place->name, 'status' => $place->readiness_status];
            }
            if ($this->normalizer->hasInconsistentCapitalization($place->name) || $this->normalizer->isSyntheticFallbackName($place->name)) {
                $attrInconsistentNames[] = ['id' => $place->id, 'name' => $place->name];
            }

            $key = ($place->destination_id ?? 0).':'.$this->normalizer->transliterationKey($place->name);
            if ($this->normalizer->transliterationKey($place->name) !== '') {
                $attrByNormAndDest[$key][] = $place;
            }
            if (filled($place->wikidata_id)) {
                $attrByWikidata[strtoupper($place->wikidata_id)][] = $place;
            }
            if ($place->geonames_id !== null) {
                $attrByGeonames[$place->geonames_id][] = $place;
            }
            if (filled($place->source_url)) {
                $attrBySourceUrl[strtolower(rtrim($place->source_url, '/'))][] = $place;
            }
        }

        $attrDupItems = collect($attrByNormAndDest)->filter(fn ($g) => count($g) > 1)->flatten(1)
            ->merge(collect($attrByWikidata)->filter(fn ($g) => count($g) > 1)->flatten(1))
            ->merge(collect($attrByGeonames)->filter(fn ($g) => count($g) > 1)->flatten(1))
            ->merge(collect($attrBySourceUrl)->filter(fn ($g) => count($g) > 1)->flatten(1))
            ->unique('id');
        $addIssue('attraction_duplicates', 'Attractions with duplicate names, Wikidata IDs, GeoNames IDs, or source URLs', 'high', 'attractions', $attrDupItems->count(), 'Compare duplicate candidates side-by-side and merge or keep separate.', $attrDupItems->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values()->all());
        $addIssue('attraction_missing_coords', 'Attractions missing or invalid coordinates', 'critical', 'attractions', count($attrMissingCoords), 'Supply verified Nepal coordinates and coordinate_source.', $attrMissingCoords);
        $addIssue('attraction_outside_nepal', 'Attractions with coordinates outside Nepal', 'critical', 'attractions', count($attrOutsideNepal), 'Correct coordinates inside Nepal or reject non-Nepal entry.', $attrOutsideNepal);
        $addIssue('attraction_orphan_destination', 'Attractions without a valid active parent destination', 'critical', 'attractions', count($attrOrphanDest), 'Assign an active Nepal destination.', $attrOrphanDest);
        $addIssue('attraction_missing_category', 'Attractions missing an active category', 'high', 'attractions', count($attrMissingCategory), 'Assign an active attraction category.', $attrMissingCategory);
        $addIssue('attraction_missing_description', 'Attractions missing a verified description', 'medium', 'attractions', count($attrMissingDescription), 'Add a source-backed description without unverified claims.', $attrMissingDescription);
        $addIssue('attraction_missing_source_attribution', 'Attractions missing source URL or provider attribution', 'high', 'attractions', count($attrMissingSourceUrl), 'Record provider, source URL, and license.', $attrMissingSourceUrl);
        $addIssue('attraction_missing_verification_date', 'Attractions missing last verification date', 'medium', 'attractions', count($attrMissingVerificationDate), 'Complete human review and set verification timestamp.', $attrMissingVerificationDate);
        $addIssue('attraction_missing_visitor_details', 'Attractions missing hours, entrance fee, contact, accessibility, or visitor notes', 'medium', 'attractions', count($attrMissingVisitorInfo), 'Populate verified visitor operations or mark unknown explicitly.', $attrMissingVisitorInfo);
        $addIssue('attraction_unusable_for_itinerary', 'Attractions excluded from itinerary generation', 'high', 'attractions', count($attrUnusableItinerary), 'Resolve planning readiness checks and publish verified attractions.', $attrUnusableItinerary);
        $addIssue('attraction_unreviewed_external', 'Unreviewed externally imported attractions', 'medium', 'attractions', count($attrUnreviewedExternal), 'Process pending review queue.', $attrUnreviewedExternal);
        $addIssue('attraction_stale_or_inactive', 'Inactive, stale, rejected, or archived attractions', 'low', 'attractions', count($attrStaleOrInactive), 'Review stale/inactive records and either re-verify or archive.', $attrStaleOrInactive);
        $addIssue('attraction_inconsistent_names', 'Attractions with placeholder or inconsistent casing names', 'low', 'attractions', count($attrInconsistentNames), 'Normalize canonical name and record local/transliteration aliases.', $attrInconsistentNames);

        // 3. Audit Source Places (`places` table - efficient SQL aggregations safe for 141k+ rows)
        $sourceTotal = Place::count();
        $sourceSyntheticNames = Place::where('name', 'like', 'OSM %')->count();
        $sourceOutsideStrictBox = Place::where(function ($q): void {
            $q->where('latitude', '<', NepalBoundaryValidator::ENVELOPE_SOUTH)
                ->orWhere('latitude', '>', NepalBoundaryValidator::ENVELOPE_NORTH)
                ->orWhere('longitude', '<', NepalBoundaryValidator::ENVELOPE_WEST)
                ->orWhere('longitude', '>', NepalBoundaryValidator::ENVELOPE_EAST);
        })->count();
        $sourceNonNpCountry = Place::where('country_code', '!=', 'NP')->count();
        $sourceMissingEnglish = Place::whereNull('name_en')->count();
        $sourceMissingDescription = Place::whereNull('description')->count();
        $sourceMissingHours = Place::whereNull('opening_hours')->count();
        $sourceMissingContact = Place::whereNull('website')->whereNull('phone')->whereNull('email')->count();
        $sourceStale = Place::where('is_stale', true)->count();

        $duplicateSourceNames = DB::table('places')
            ->selectRaw('LOWER(TRIM(name)) as norm_name, COUNT(*) as cnt')
            ->where('name', 'not like', 'OSM %')
            ->groupBy(DB::raw('LOWER(TRIM(name))'))
            ->havingRaw('COUNT(*) > 1')
            ->count();

        $duplicateSourceWikidata = DB::table('places')
            ->whereNotNull('wikidata_id')
            ->selectRaw('wikidata_id, COUNT(*) as cnt')
            ->groupBy('wikidata_id')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        $nonNpSamples = Place::where('country_code', '!=', 'NP')->limit(10)->get(['id', 'name', 'country_code', 'osm_type', 'osm_id'])->toArray();
        $outsideBoxSamples = Place::where(function ($q): void {
            $q->where('latitude', '<', NepalBoundaryValidator::ENVELOPE_SOUTH)
                ->orWhere('latitude', '>', NepalBoundaryValidator::ENVELOPE_NORTH)
                ->orWhere('longitude', '<', NepalBoundaryValidator::ENVELOPE_WEST)
                ->orWhere('longitude', '>', NepalBoundaryValidator::ENVELOPE_EAST);
        })->limit(10)->get(['id', 'name', 'latitude', 'longitude', 'osm_type', 'osm_id'])->toArray();

        $addIssue('source_non_np_country_code', 'Imported source places with non-Nepal country code', 'high', 'places', $sourceNonNpCountry, 'Verify addr:country overrides (e.g., Kathmandu store tagged MY) and enforce NP for Nepal coordinates.', $nonNpSamples);
        $addIssue('source_outside_nepal_box', 'Imported source places outside strict Nepal bounding envelope', 'high', 'places', $sourceOutsideStrictBox, 'Inspect cross-border or erroneous coordinates via Nepal boundary validator.', $outsideBoxSamples);
        $addIssue('source_unreviewed_imports', 'Imported source places awaiting review or promotion', 'medium', 'places', $sourceTotal, 'Promote verified tourist attractions via admin source review queue.', []);
        $addIssue('source_synthetic_names', 'Imported source places with synthetic OSM placeholder names', 'medium', 'places', $sourceSyntheticNames, 'Resolve real local/English names before promoting to attraction catalog.', []);
        $addIssue('source_duplicate_wikidata', 'Imported source places sharing identical Wikidata ID across node/way/relation', 'high', 'places', $duplicateSourceWikidata, 'Consolidate cross-representation node/way/relation entries using PlaceMatchingService.', []);
        $addIssue('source_duplicate_names', 'Imported source places with repeated normalized names', 'low', 'places', $duplicateSourceNames, 'Inspect close-proximity clusters for node/way/relation duplicates.', []);
        $addIssue('source_missing_en_names', 'Imported source places missing English name (name:en)', 'low', 'places', $sourceMissingEnglish, 'Generate transliterations or review English names for Devanagari/local labels.', []);
        $addIssue('source_missing_descriptions', 'Imported source places missing description tag', 'low', 'places', $sourceMissingDescription, 'Add source-backed descriptions upon promotion.', []);
        $addIssue('source_missing_hours', 'Imported source places missing raw opening_hours tag', 'low', 'places', $sourceMissingHours, 'Verify structured opening hours with official sources before planning.', []);
        $addIssue('source_missing_contact', 'Imported source places missing website, phone, and email', 'low', 'places', $sourceMissingContact, 'Verify official contact details before publishing.', []);
        $addIssue('source_stale_records', 'Imported source places marked stale from snapshot absence', 'medium', 'places', $sourceStale, 'Review stale source records and archive or reconfirm.', []);

        // 4. Open governance queues
        $pendingReviewTasks = PlaceReviewTask::where('status', 'pending')->count();
        $pendingDuplicateCandidates = PlaceDuplicateCandidate::where('status', 'pending')->count();
        $addIssue('pending_review_tasks', 'Pending field-conflict, stale, or geocode review tasks', 'high', 'governance', $pendingReviewTasks, 'Resolve pending review tasks in Admin Review Queue.', []);
        $addIssue('pending_duplicate_candidates', 'Unresolved duplicate place candidates', 'high', 'governance', $pendingDuplicateCandidates, 'Compare and merge/split or dismiss in Duplicate Candidates queue.', []);

        // Severity totals
        $severityTotals = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($issues as $issue) {
            $severityTotals[$issue['severity']] = ($severityTotals[$issue['severity']] ?? 0) + $issue['count'];
        }

        $severityOrder = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
        usort($issues, fn ($a, $b) => [$severityOrder[$a['severity']] ?? 9, -$a['count']] <=> [$severityOrder[$b['severity']] ?? 9, -$b['count']]);

        $itineraryReadyCount = $attractions->filter(fn (Attraction $place) => $place->isReadyForItinerary() && $this->readiness->check($place)['ready'])->count();

        $totals = [
            'destinations' => $destinations->count(),
            'destinations_active' => $destinations->where('is_active', true)->count(),
            'destinations_verified' => $destinations->whereNotNull('verified_at')->count(),
            'attractions' => $attractions->count(),
            'attractions_published' => $attractions->where('readiness_status', 'published')->count(),
            'attractions_verified' => $attractions->where('verification_status', 'verified')->count(),
            'attractions_itinerary_ready' => $itineraryReadyCount,
            'attractions_unusable_for_itinerary' => count($attrUnusableItinerary),
            'source_places' => $sourceTotal,
            'pending_review_tasks' => $pendingReviewTasks,
            'pending_duplicate_candidates' => $pendingDuplicateCandidates,
            'average_attraction_quality_score' => $attractions->isNotEmpty()
                ? round($attractions->avg(fn (Attraction $a) => $a->quality_score ?? $this->scores->evaluateAttraction($a)['score']), 2)
                : 0.0,
            'average_destination_quality_score' => $destinations->isNotEmpty()
                ? round($destinations->avg(fn (Destination $d) => $d->quality_score ?? $this->scores->evaluateDestination($d)['score']), 2)
                : 0.0,
        ];

        $durationMs = (int) round((microtime(true) - $started) * 1000);
        $report = [
            'generated_at' => now()->toIso8601String(),
            'scope' => $scope,
            'duration_ms' => $durationMs,
            'totals' => $totals,
            'severity_totals' => $severityTotals,
            'issues' => $issues,
        ];

        if ($persist) {
            $audit = DataQualityAudit::create([
                'generated_by_user_id' => $actor?->id,
                'scope' => $scope,
                'totals_json' => $totals,
                'summary_json' => $severityTotals,
                'issues_json' => $issues,
                'duration_ms' => $durationMs,
            ]);
            $report['audit_id'] = $audit->id;
        }

        return $report;
    }
}
