<?php

namespace App\Http\Requests\Geographic;

use App\Models\Attraction;
use Illuminate\Validation\Rule;

class ExploreRequest extends LocalPlaceSearchRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'trip_id' => ['nullable', 'integer', 'min:1'],
            'catalog' => ['nullable', 'in:sources,attractions'],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'category_id' => ['nullable', 'integer', 'exists:attraction_categories,id'],
            'max_duration_minutes' => ['nullable', 'integer', 'min:10', 'max:1440'],
            'indoor_outdoor' => ['nullable', Rule::in(['indoor', 'outdoor', 'mixed', 'both', 'unknown'])],
            'family_friendly' => ['nullable', 'boolean'],
            'accessible_only' => ['nullable', 'boolean'],
            'elderly_friendly' => ['nullable', 'boolean'],
            'free_only' => ['nullable', 'boolean'],
            'max_fee' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'open_now' => ['nullable', 'boolean'],
            'open_on' => ['nullable', 'date_format:Y-m-d'],
            'verification_status' => ['nullable', Rule::in(['unverified', 'needs_review', 'verified', 'rejected', 'draft', 'imported', 'published', 'stale', 'archived'])],
            'readiness_status' => ['nullable', Rule::in(Attraction::READINESS_STATES)],
            'min_quality_score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
    }
}
