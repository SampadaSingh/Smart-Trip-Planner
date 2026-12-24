<?php

namespace App\Http\Requests\Admin;

use App\Models\TravelPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Corrections to an imported package. Source, price, days and photo credits always come from the import. */
class TravelPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->hasRole('admin'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'package_type' => ['required', Rule::in(array_keys(TravelPackage::TYPES))],
            'region' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['nullable', 'in:easy,moderate,hard'],
            'duration_days' => ['nullable', 'integer', 'between:1,120'],
            'max_altitude_m' => ['nullable', 'integer', 'between:0,9000'],
            'description' => ['nullable', 'string', 'max:5000'],
            'best_season' => ['nullable', 'string', 'max:255'],
            'accommodation_summary' => ['nullable', 'string', 'max:255'],
            'meals_summary' => ['nullable', 'string', 'max:255'],
            'transport_summary' => ['nullable', 'string', 'max:255'],
            'permit_notes' => ['nullable', 'string', 'max:255'],
            'linked_route_id' => ['nullable', 'integer', Rule::exists('trekking_routes', 'id')->where('source_type', 'curated')],
        ];
    }

    public function attributes(): array
    {
        return ['package_type' => 'type', 'duration_days' => 'duration', 'max_altitude_m' => 'maximum altitude', 'linked_route_id' => 'curated route'];
    }
}
