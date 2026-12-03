<?php

namespace App\Http\Requests\Geographic;

use App\Models\Attraction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlaceSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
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
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius' => ['nullable', 'integer', 'between:100,100000'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('radius') && (! $this->filled('latitude') || ! $this->filled('longitude'))) {
                $validator->errors()->add('latitude', 'Provide latitude and longitude when filtering by distance radius.');
            }
        }];
    }
}
