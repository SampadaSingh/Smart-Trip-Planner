<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceMedia;
use App\Models\PlaceReviewTask;

class DataQualityScoreService
{
    public function __construct(
        private NepalBoundaryValidator $boundary,
        private PlaceNameNormalizer $normalizer,
    ) {}

    public function evaluateAttraction(Attraction $place): array
    {
        $place->loadMissing(['destination', 'category', 'weeklyHours', 'media', 'provenances']);

        $breakdown = [];
        $missing = [];
        $score = 0.0;

        // 1. Valid Nepal coordinates (12 pts)
        $coordCheck = $this->boundary->validate(
            $place->latitude !== null ? (float) $place->latitude : null,
            $place->longitude !== null ? (float) $place->longitude : null
        );
        $coordPts = 0;
        if ($coordCheck['valid_coordinates'] && $coordCheck['in_nepal']) {
            $coordPts = $place->coordinates_verified_at !== null && $place->coordinate_source === 'administrator' ? 12 : 8;
        } elseif ($coordCheck['valid_coordinates']) {
            $missing[] = 'coordinates_outside_nepal';
        } else {
            $missing[] = 'coordinates';
        }
        $breakdown['coordinates'] = ['earned' => $coordPts, 'max' => 12];
        $score += $coordPts;

        // 2. Valid active destination relationship (8 pts)
        $destValid = $place->destination !== null && (bool) $place->destination->is_active;
        $destPts = $destValid ? 8 : 0;
        if (! $destValid) {
            $missing[] = 'active_destination';
        }
        $breakdown['destination'] = ['earned' => $destPts, 'max' => 8];
        $score += $destPts;

        // 3. Canonical name & slug (8 pts)
        $synthetic = $this->normalizer->isSyntheticFallbackName($place->name);
        $hasSlug = filled($place->slug);
        $namePts = (! $synthetic && $hasSlug) ? 8 : ($hasSlug ? 3 : 0);
        if ($synthetic) {
            $missing[] = 'canonical_name';
        }
        if (! $hasSlug) {
            $missing[] = 'slug';
        }
        $breakdown['name_and_slug'] = ['earned' => $namePts, 'max' => 8];
        $score += $namePts;

        // 4. Category (6 pts)
        $catValid = $place->category !== null && (bool) $place->category->is_active;
        $catPts = $catValid ? ($place->subcategory ? 6 : 5) : 0;
        if (! $catValid) {
            $missing[] = 'category';
        }
        $breakdown['category'] = ['earned' => $catPts, 'max' => 6];
        $score += $catPts;

        // 5. Description (8 pts)
        $descPts = 0;
        if (filled($place->description) && filled($place->short_description)) {
            $descPts = 8;
        } elseif (filled($place->description)) {
            $descPts = 6;
            $missing[] = 'short_description';
        } else {
            $missing[] = 'description';
        }
        $breakdown['description'] = ['earned' => $descPts, 'max' => 8];
        $score += $descPts;

        // 6. Source attribution (10 pts)
        $hasProvenance = $place->provenances->isNotEmpty();
        $hasSourceUrl = filled($place->source_url);
        $hasLicense = filled($place->source_license);
        $sourcePts = ($hasSourceUrl ? 4 : 0) + (($place->source_provider || $place->source_name) ? 3 : 0) + (($hasLicense || $hasProvenance) ? 3 : 0);
        if (! $hasSourceUrl) {
            $missing[] = 'source_url';
        }
        if (! $hasLicense) {
            $missing[] = 'source_license';
        }
        $breakdown['source_attribution'] = ['earned' => $sourcePts, 'max' => 10];
        $score += $sourcePts;

        // 7. Official website or contact info (5 pts)
        $contactPts = ($place->website ? 3 : 0) + (($place->phone || $place->email) ? 2 : 0);
        if (! $place->website) {
            $missing[] = 'website';
        }
        if (! $place->phone && ! $place->email) {
            $missing[] = 'contact_details';
        }
        $breakdown['website_and_contact'] = ['earned' => $contactPts, 'max' => 5];
        $score += $contactPts;

        // 8. Visitor information & accessibility (8 pts)
        $hasSuitability = $place->child_suitability !== 'unknown' || $place->elderly_suitability !== 'unknown' || $place->mobility_suitability !== 'unknown';
        $visitorPts = (filled($place->accessibility_notes) ? 4 : 0)
            + (filled($place->visitor_notes) || filled($place->seasonal_notes) ? 2 : 0)
            + ($place->indoor_outdoor ? 1 : 0)
            + ($hasSuitability ? 1 : 0);
        if (! filled($place->accessibility_notes)) {
            $missing[] = 'accessibility_notes';
        }
        if (! filled($place->visitor_notes)) {
            $missing[] = 'visitor_notes';
        }
        $breakdown['visitor_information'] = ['earned' => $visitorPts, 'max' => 8];
        $score += $visitorPts;

        // 9. Opening hours (10 pts)
        $hoursPts = 0;
        if ($place->hours_status === 'reviewed' && $place->hours_verified_at !== null && $place->weeklyHours->count() >= 7) {
            $hoursPts = 10;
        } elseif (filled($place->opening_hours) || $place->weeklyHours->isNotEmpty()) {
            $hoursPts = 4;
            $missing[] = 'reviewed_opening_hours';
        } else {
            $missing[] = 'opening_hours';
        }
        $breakdown['opening_hours'] = ['earned' => $hoursPts, 'max' => 10];
        $score += $hoursPts;

        // 10. Entrance fees (8 pts)
        $feePts = 0;
        if ($place->entrance_fee !== null && filled($place->fee_currency) && filled($place->fee_basis) && filled($place->fee_source_notes)) {
            $feePts = $place->fee_verified_at !== null ? 8 : 7;
        } elseif ($place->entrance_fee !== null) {
            $feePts = 4;
            $missing[] = 'fee_basis_or_source';
        } else {
            $missing[] = 'entrance_fee';
        }
        $breakdown['fees'] = ['earned' => $feePts, 'max' => 8];
        $score += $feePts;

        // 11. Estimated visit duration (6 pts)
        $durPts = 0;
        if ((int) $place->estimated_visit_minutes > 0 && filled($place->duration_source_notes)) {
            $durPts = 6;
        } elseif ((int) $place->estimated_visit_minutes > 0) {
            $durPts = 4;
            $missing[] = 'duration_source_notes';
        } else {
            $missing[] = 'estimated_visit_minutes';
        }
        $breakdown['visit_duration'] = ['earned' => $durPts, 'max' => 6];
        $score += $durPts;

        // 12. Photo availability with legal attribution (5 pts)
        $activeMedia = $place->relationLoaded('media')
            ? $place->media->where('is_active', true)
            : PlaceMedia::where('attraction_id', $place->id)->where('is_active', true)->get();
        $hasLicensedMedia = $activeMedia->contains(fn (PlaceMedia $media) => filled($media->license) && filled($media->creator_name) && filled($media->source_url));
        $photoPts = $hasLicensedMedia ? 5 : (filled($place->image_path) ? 2 : 0);
        if (! $hasLicensedMedia) {
            $missing[] = 'attributed_media';
        }
        $breakdown['photo_availability'] = ['earned' => $photoPts, 'max' => 5];
        $score += $photoPts;

        // 13. Verification recency (6 pts)
        $recencyPts = 0;
        if ($place->last_verified_at !== null) {
            $days = $place->last_verified_at->diffInDays(today());
            $recencyPts = $days <= 365 ? 6 : 3;
            if ($days > 365) {
                $missing[] = 'verification_recency';
            }
        } else {
            $missing[] = 'verification_date';
        }
        $breakdown['verification_recency'] = ['earned' => $recencyPts, 'max' => 6];
        $score += $recencyPts;

        // 14. Provider agreement & Duplicate risk penalties
        $pendingTasks = PlaceReviewTask::where('entity_type', 'attraction')
            ->where('entity_id', $place->id)
            ->where('status', 'pending')
            ->get();
        $conflictsCount = $pendingTasks->whereIn('task_type', ['field_conflict', 'ambiguous_geocode', 'boundary_check'])->count();

        $duplicateCandidates = PlaceDuplicateCandidate::where('status', 'pending')
            ->where(function ($q) use ($place): void {
                $q->where(fn ($left) => $left->where('left_type', 'attraction')->where('left_id', $place->id))
                    ->orWhere(fn ($right) => $right->where('right_type', 'attraction')->where('right_id', $place->id));
            })
            ->get();

        $duplicateRisk = match (true) {
            $duplicateCandidates->whereIn('confidence_level', ['exact_match', 'strong_match', 'conflict_requires_review'])->isNotEmpty() => 'high',
            $duplicateCandidates->isNotEmpty() => 'possible',
            default => 'none',
        };

        $providerAgreement = $conflictsCount > 0 ? 'conflict' : 'aligned';
        $penalty = ($conflictsCount * 5) + ($duplicateRisk === 'high' ? 10 : ($duplicateRisk === 'possible' ? 5 : 0)) + ($place->is_stale ? 15 : 0);
        $score = max(0.0, min(100.0, round($score - $penalty, 2)));

        $breakdown['provider_agreement'] = [
            'status' => $providerAgreement,
            'pending_conflicts' => $conflictsCount,
        ];
        $breakdown['duplicate_risk'] = [
            'level' => $duplicateRisk,
            'pending_candidates' => $duplicateCandidates->count(),
            'penalty' => $penalty,
        ];

        $bulkBlockers = $this->safeBulkApprovalBlockers($place, $coordCheck, $synthetic, $duplicateRisk, $pendingTasks->count());

        return [
            'score' => $score,
            'missing_fields' => array_values(array_unique($missing)),
            'breakdown' => $breakdown,
            'provider_agreement' => $providerAgreement,
            'duplicate_risk' => $duplicateRisk,
            'passes_safe_bulk_approval' => $bulkBlockers === [],
            'bulk_approval_blockers' => $bulkBlockers,
        ];
    }

    public function evaluateDestination(Destination $destination): array
    {
        $destination->loadMissing(['aliases', 'media', 'provenances']);
        $breakdown = [];
        $missing = [];
        $score = 0.0;

        // 1. Valid Nepal coordinates (18 pts)
        $coordCheck = $this->boundary->validate(
            $destination->latitude !== null ? (float) $destination->latitude : null,
            $destination->longitude !== null ? (float) $destination->longitude : null
        );
        $coordPts = $coordCheck['valid_coordinates'] && $coordCheck['in_nepal']
            ? ($destination->verified_at !== null ? 18 : 12)
            : 0;
        if (! $coordCheck['valid_coordinates']) {
            $missing[] = 'coordinates';
        } elseif (! $coordCheck['in_nepal']) {
            $missing[] = 'coordinates_outside_nepal';
        }
        $breakdown['coordinates'] = ['earned' => $coordPts, 'max' => 18];
        $score += $coordPts;

        // 2. Identity & Hierarchy (18 pts)
        $hasNameSlug = ! $this->normalizer->isSyntheticFallbackName($destination->name) && filled($destination->slug);
        $hasAdmin = filled($destination->country_code) && filled($destination->destination_type) && (filled($destination->province) || filled($destination->district) || $destination->parent_id !== null);
        $idPts = ($hasNameSlug ? 10 : 0) + ($hasAdmin ? 8 : (filled($destination->country_code) ? 4 : 0));
        if (! $hasNameSlug) {
            $missing[] = 'canonical_name_or_slug';
        }
        if (! filled($destination->province) && ! filled($destination->district)) {
            $missing[] = 'province_or_district';
        }
        $breakdown['identity_and_hierarchy'] = ['earned' => $idPts, 'max' => 18];
        $score += $idPts;

        // 3. Description & Seasonal notes (16 pts)
        $descPts = (filled($destination->description) ? 11 : 0) + (filled($destination->best_season_notes) ? 5 : 0);
        if (! filled($destination->description)) {
            $missing[] = 'description';
        }
        if (! filled($destination->best_season_notes)) {
            $missing[] = 'best_season_notes';
        }
        $breakdown['description'] = ['earned' => $descPts, 'max' => 16];
        $score += $descPts;

        // 4. Source attribution & License (14 pts)
        $srcPts = (filled($destination->source_url) ? 6 : 0) + (filled($destination->verification_source) ? 4 : 0) + (filled($destination->source_license) ? 4 : 0);
        if (! filled($destination->source_url)) {
            $missing[] = 'source_url';
        }
        if (! filled($destination->source_license)) {
            $missing[] = 'source_license';
        }
        $breakdown['source_attribution'] = ['earned' => $srcPts, 'max' => 14];
        $score += $srcPts;

        // 5. Authority & External IDs (14 pts)
        $extPts = (filled($destination->official_website) ? 4 : 0)
            + (filled($destination->authority_reference) ? 4 : 0)
            + (filled($destination->osm_id) ? 2 : 0)
            + (filled($destination->wikidata_id) ? 2 : 0)
            + (filled($destination->geonames_id) ? 2 : 0);
        if (! filled($destination->official_website)) {
            $missing[] = 'official_website';
        }
        if (! filled($destination->authority_reference)) {
            $missing[] = 'authority_reference';
        }
        if (! filled($destination->wikidata_id)) {
            $missing[] = 'wikidata_id';
        }
        $breakdown['authority_and_identifiers'] = ['earned' => $extPts, 'max' => 14];
        $score += $extPts;

        // 6. Media & Verification recency (20 pts)
        $hasMedia = filled($destination->hero_image) || $destination->media->where('is_active', true)->isNotEmpty();
        $verPts = ($destination->verified_at !== null ? 14 : 0) + ($hasMedia ? 6 : 0);
        if ($destination->verified_at === null) {
            $missing[] = 'verified_at';
        }
        if (! $hasMedia) {
            $missing[] = 'hero_or_attributed_media';
        }
        $breakdown['verification_and_media'] = ['earned' => $verPts, 'max' => 20];
        $score += $verPts;

        $pendingDuplicates = PlaceDuplicateCandidate::where('status', 'pending')
            ->where(function ($q) use ($destination): void {
                $q->where(fn ($l) => $l->where('left_type', 'destination')->where('left_id', $destination->id))
                    ->orWhere(fn ($r) => $r->where('right_type', 'destination')->where('right_id', $destination->id));
            })
            ->count();

        $duplicateRisk = $pendingDuplicates > 0 ? 'possible' : 'none';
        $score = max(0.0, min(100.0, round($score - ($pendingDuplicates * 8), 2)));

        return [
            'score' => $score,
            'missing_fields' => array_values(array_unique($missing)),
            'breakdown' => $breakdown,
            'duplicate_risk' => $duplicateRisk,
            'provider_agreement' => 'aligned',
        ];
    }

    public function refreshAttraction(Attraction $place): array
    {
        $evaluation = $this->evaluateAttraction($place);
        $place->forceFill([
            'quality_score' => $evaluation['score'],
            'completeness_details' => $evaluation,
        ])->saveQuietly();

        return $evaluation;
    }

    public function refreshDestination(Destination $destination): array
    {
        $evaluation = $this->evaluateDestination($destination);
        $destination->forceFill([
            'quality_score' => $evaluation['score'],
            'completeness_details' => $evaluation,
        ])->saveQuietly();

        return $evaluation;
    }

    public function recomputeAll(): array
    {
        $destCount = 0;
        Destination::query()->chunkById(100, function ($rows) use (&$destCount): void {
            foreach ($rows as $row) {
                $this->refreshDestination($row);
                $destCount++;
            }
        });

        $attrCount = 0;
        Attraction::query()->chunkById(100, function ($rows) use (&$attrCount): void {
            foreach ($rows as $row) {
                $this->refreshAttraction($row);
                $attrCount++;
            }
        });

        return ['destinations' => $destCount, 'attractions' => $attrCount];
    }

    private function safeBulkApprovalBlockers(
        Attraction $place,
        array $coordCheck,
        bool $syntheticName,
        string $duplicateRisk,
        int $pendingTaskCount
    ): array {
        $blockers = [];
        if (! $place->is_active) {
            $blockers[] = 'inactive_record';
        }
        if ($place->is_stale || $place->readiness_status === 'stale') {
            $blockers[] = 'stale_record';
        }
        if (in_array($place->readiness_status, ['rejected', 'archived'], true) || $place->merged_into_attraction_id !== null) {
            $blockers[] = 'rejected_archived_or_merged';
        }
        if ($syntheticName) {
            $blockers[] = 'synthetic_placeholder_name';
        }
        if (! $coordCheck['valid_coordinates'] || ! $coordCheck['in_nepal']) {
            $blockers[] = 'coordinates_invalid_or_outside_nepal';
        }
        if ($place->destination === null || ! $place->destination->is_active) {
            $blockers[] = 'missing_or_inactive_destination';
        }
        if ($place->category === null || ! $place->category->is_active) {
            $blockers[] = 'missing_or_inactive_category';
        }
        if (! filled($place->description)) {
            $blockers[] = 'missing_description';
        }
        if (! filled($place->source_url) && ! filled($place->source_provider)) {
            $blockers[] = 'missing_source_attribution';
        }
        if ($duplicateRisk !== 'none') {
            $blockers[] = 'unresolved_duplicate_candidate';
        }
        if ($pendingTaskCount > 0) {
            $blockers[] = 'unresolved_review_tasks';
        }

        return $blockers;
    }
}
