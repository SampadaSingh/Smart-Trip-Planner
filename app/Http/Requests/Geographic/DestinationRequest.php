<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DestinationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active && $this->user()?->hasRole('admin');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'destination_type' => ['required', 'in:country,province,district,city,town,village,region,locality,area'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'verification_source' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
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
