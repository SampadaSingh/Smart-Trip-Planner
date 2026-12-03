<?php

namespace App\Services\Planning;

use App\Models\Attraction;
use App\Services\Geographic\NepalBoundaryValidator;

class PlanningReadinessService
{
    public function __construct(
        private OpeningHoursService $hours,
        private ?NepalBoundaryValidator $boundary = null,
    ) {
        $this->boundary ??= new NepalBoundaryValidator;
    }

    public function check(Attraction $place): array
    {
        $place->loadMissing(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions']);
        $missing = [];
        $require = function (bool $valid, string $code, string $message) use (&$missing) {
            if (! $valid) {
                $missing[] = ['code' => $code, 'message' => $message];
            }
        };
        $require($place->is_active && (bool) $place->destination?->is_active, 'destination', 'Activate the attraction and assign an active destination.');
        $require((bool) $place->category?->is_active, 'category', 'Assign an active attraction category.');
        $require($place->verification_status === 'verified' && $place->last_verified_at !== null, 'review', 'Complete administrator review and verification.');
        $require(
            ! (bool) $place->is_stale
                && $place->merged_into_attraction_id === null
                && in_array($place->readiness_status, ['verified', 'published'], true),
            'readiness',
            'Attraction must be in verified or published state and not stale, draft, rejected, or archived.'
        );
        $coordinates = $place->latitude !== null && $place->longitude !== null && abs((float) $place->latitude) <= 90 && abs((float) $place->longitude) <= 180;
        $inNepal = $coordinates && $this->boundary->isWithinNepal((float) $place->latitude, (float) $place->longitude);
        $require($coordinates && filled($place->coordinate_source) && filled($place->coordinate_notes) && $place->coordinates_verified_at !== null, 'coordinates', 'Review coordinates/entrance, coordinate provenance notes and verification date.');
        $require(! $coordinates || $inNepal, 'nepal_boundary', 'Coordinates must fall within Nepal boundaries.');
        $require((int) $place->estimated_visit_minutes > 0 && filled($place->duration_source_notes), 'duration', 'Supply a positive visit duration and its source or reviewed basis.');
        $require($place->entrance_fee !== null && (float) $place->entrance_fee >= 0, 'fee', 'Record a sourced entry fee, or explicitly record zero for known free admission.');
        $require(array_key_exists($place->fee_currency ?? '', config('travel.currencies', [])) && in_array($place->fee_basis, ['per_person', 'per_group'], true) && filled($place->fee_source_notes), 'fee_basis', 'Select a supported fee currency, cost basis and source notes.');
        $require(filled($place->accessibility_notes), 'accessibility', 'Record reviewed accessibility information, including any known limitations.');
        $require($place->tags->contains(fn ($tag) => $tag->is_active && $tag->pivot->weight !== null && (float) $tag->pivot->weight > 0 && (float) $tag->pivot->weight <= 1)
            && ! $place->tags->contains(fn ($tag) => $tag->is_active && ($tag->pivot->weight === null || (float) $tag->pivot->weight < 0 || (float) $tag->pivot->weight > 1)), 'interests', 'Review weights for all active tag associations and assign at least one positive interest weight.');
        [$weekly, $exceptions] = $this->hours->rows($place);
        $require($place->hours_status === 'reviewed' && filled($place->hours_source_notes) && $place->hours_verified_at !== null
            && in_array($place->hours_timezone, timezone_identifiers_list(), true) && $this->hours->completeWeek($weekly)
            && ! collect($exceptions)->contains(fn ($row) => empty($row['verified_at']))
            && ! $this->hours->validationErrors($weekly, $exceptions), 'hours', 'Review structured hours for all seven weekdays, timezone, source and verification date. Missing hours mean unknown.');

        return [
            'ready' => $missing === [],
            'status' => $missing ? 'incomplete_data' : 'ready',
            'missing' => $missing,
            'scope' => 'Catalog evidence only; route availability, party costs and dated itinerary feasibility still need validation.',
        ];
    }
}
