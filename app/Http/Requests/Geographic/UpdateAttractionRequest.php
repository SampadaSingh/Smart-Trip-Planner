<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAttractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('attraction')) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],
            'destination_id' => ['required', 'integer', 'exists:destinations,id'],
            'category_id' => ['nullable', 'integer', 'exists:attraction_categories,id'],
            'description' => ['nullable', 'string', 'max:10000'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:1000'],
            'opening_hours' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
            'phone' => ['nullable', 'string', 'max:100'],
            'estimated_visit_minutes' => ['nullable', 'integer', 'between:1,65535'],
            'entrance_fee' => ['nullable', 'numeric', 'between:0,99999999.99'],
            'accessibility_notes' => ['nullable', 'string', 'max:5000'],
            'verification_status' => ['required', Rule::in(['unverified', 'needs_review', 'verified'])],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $input = $this->all();
            if (array_key_exists('latitude', $input) !== array_key_exists('longitude', $input)) {
                $validator->errors()->add(array_key_exists('latitude', $input) ? 'longitude' : 'latitude', 'Submit both coordinate fields, or omit both. Both may be empty to clear the location.');
            }
        }];
    }
}
