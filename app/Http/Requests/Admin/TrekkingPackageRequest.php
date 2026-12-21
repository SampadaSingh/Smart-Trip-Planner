<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Package-level trek metadata. Stages and trail geometry stay owned by catalog:import-treks. */
class TrekkingPackageRequest extends FormRequest
{
    public const DIFFICULTIES = ['easy', 'moderate', 'hard', 'unknown'];

    public const ROUTE_TYPES = ['trek', 'hike'];

    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->hasRole('admin'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'route_type' => ['required', Rule::in(self::ROUTE_TYPES)],
            'region' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['required', Rule::in(self::DIFFICULTIES)],
            'typical_days' => ['nullable', 'integer', 'between:1,60'],
            'start_name' => ['nullable', 'string', 'max:150'],
            'end_name' => ['nullable', 'string', 'max:150'],
            'total_distance_km' => ['nullable', 'numeric', 'between:0,2000'],
            'max_altitude_m' => ['nullable', 'integer', 'between:0,9000'],
            'description' => ['nullable', 'string', 'max:10000'],
            'season_notes' => ['nullable', 'string', 'max:2000'],
            'permit_notes' => ['nullable', 'string', 'max:2000'],
            'source_name' => ['nullable', 'string', 'max:150'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['is_active' => 'publication status', 'typical_days' => 'duration', 'total_distance_km' => 'distance', 'max_altitude_m' => 'maximum altitude'];
    }
}
