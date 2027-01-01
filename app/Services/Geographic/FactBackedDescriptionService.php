<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use App\Support\Duration;

class FactBackedDescriptionService
{
    private const KINDS = ['Heritage' => 'Heritage site', 'Parks and gardens' => 'Park or garden'];

    /**
     * A short neutral introduction for a place without a description of its own, from its stored type and
     * area. Fees, opening hours and how a value was checked are shown elsewhere and never repeated here.
     */
    public function composeAttractionSummary(Attraction $place): ?string
    {
        $place->loadMissing(['destination', 'category']);

        $kind = $place->category?->name ?? ($place->subcategory ? ucfirst(str_replace('_', ' ', $place->subcategory)) : null);
        $kind = self::KINDS[$kind] ?? $kind;
        $destination = $place->destination?->name;

        $parts = [];
        if ($kind || $destination) {
            $parts[] = trim(($kind ?? 'Place').($destination ? ' in '.$destination : '')).'.';
        }
        if ((int) $place->estimated_visit_minutes > 0) {
            $parts[] = 'Allow about '.Duration::text($place->estimated_visit_minutes).' for a visit.';
        }
        if ($accessibility = $place->visitorAccessibility()) {
            $parts[] = 'Accessibility: '.rtrim($accessibility, '.').'.';
        }

        return $parts !== [] ? implode(' ', $parts) : null;
    }
}
