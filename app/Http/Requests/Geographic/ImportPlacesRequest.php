<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportPlacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active && $this->user()?->hasRole('admin');
    }

    public function rules(): array
    {
        return [
            'destination_id' => ['required', 'integer', 'exists:destinations,id'],
            'scope_type' => ['required', Rule::in(['city', 'radius', 'bbox', 'area'])],
            'city' => ['required_if:scope_type,city', 'nullable', 'string', 'max:120'],
            'lat' => ['required_if:scope_type,radius', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['required_if:scope_type,radius', 'nullable', 'numeric', 'between:-180,180'],
            'radius' => ['required_if:scope_type,radius', 'nullable', 'integer', 'between:100,25000'],
            'bbox' => ['required_if:scope_type,bbox', 'nullable', 'string', 'max:120'],
            'area_id' => ['required_if:scope_type,area', 'nullable', 'integer', 'min:1', 'max:5000000000'],
            'categories' => ['required', 'array', 'min:1', 'max:30'],
            'categories.*' => ['required', 'string', Rule::in(array_keys(config('geographic.categories', [])))],
            'operation' => ['required', Rule::in(['import', 'sync'])],
            'dry_run' => ['nullable', 'boolean'],
        ];
    }
}
