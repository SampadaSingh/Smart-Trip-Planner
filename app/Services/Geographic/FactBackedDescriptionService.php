<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use App\Services\TravelPackages\VisitorType;

class FactBackedDescriptionService
{
    /**
     * Compose a factual summary strictly from stored verified attributes.
     * Never invents entrance fees, opening hours, accessibility, or safety claims.
     */
    public function composeAttractionSummary(Attraction $place): ?string
    {
        $place->loadMissing(['destination', 'category']);

        $parts = [];
        $category = $place->category?->name ?? ($place->subcategory ? str_replace('_', ' ', $place->subcategory) : null);
        $destination = $place->destination?->name;

        if ($category && $destination) {
            $parts[] = "{$place->name} is a {$category} located in {$destination}.";
        } elseif ($destination) {
            $parts[] = "{$place->name} is located in {$destination}.";
        }

        if (in_array($place->indoor_outdoor, ['indoor', 'outdoor', 'mixed'], true)) {
            $parts[] = match ($place->indoor_outdoor) {
                'indoor' => 'Setting: indoor venue.',
                'outdoor' => 'Setting: outdoor site.',
                'mixed' => 'Setting: combined indoor and outdoor site.',
            };
        }

        if ((int) $place->estimated_visit_minutes > 0 && filled($place->duration_source_notes)) {
            $parts[] = "Typical reviewed visit duration: {$place->estimated_visit_minutes} minutes.";
        }

        $fee = $place->displayFee(VisitorType::current());
        if ($fee !== null && filled($place->fee_currency) && filled($place->fee_basis) && filled($place->fee_source_notes)) {
            $feeText = (float) $fee === 0.0
                ? 'Confirmed free admission'
                : "Recorded entry fee: {$fee} {$place->fee_currency} (".str_replace('_', ' ', $place->fee_basis).')';
            $parts[] = $feeText.'.';
        }

        if ($place->hours_status === 'reviewed' && $place->hours_verified_at !== null) {
            $parts[] = 'Opening schedule verified as of '.$place->hours_verified_at->format('Y-m-d').'.';
        }

        if (filled($place->accessibility_notes)) {
            $parts[] = 'Accessibility note: '.rtrim($place->accessibility_notes, '.').'.';
        }

        return $parts !== [] ? implode(' ', $parts) : null;
    }
}
