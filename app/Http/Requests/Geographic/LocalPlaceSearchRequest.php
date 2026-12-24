<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LocalPlaceSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $nearby = $this->routeIs('api.osm.places.nearby');
        $bounds = $this->routeIs('api.osm.places.bounds');

        return [
            'q' => ['nullable', 'string', 'max:150'],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'category' => ['nullable', 'string', 'max:80', 'exists:place_categories,slug'],
            'city' => ['nullable', 'string', 'max:180'],
            'country' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/D'],
            'locale' => ['nullable', 'in:en,ne'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'latitude' => [$nearby ? 'required' : 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => [$nearby ? 'required' : 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius' => ['sometimes', 'integer', 'between:1,50000', 'required_with:latitude'],
            'south' => [$bounds ? 'required' : 'nullable', 'numeric', 'between:-90,90', 'required_with:north,west,east'],
            'north' => [$bounds ? 'required' : 'nullable', 'numeric', 'between:-90,90', 'required_with:south,west,east'],
            'west' => [$bounds ? 'required' : 'nullable', 'numeric', 'between:-180,180', 'required_with:south,north,east'],
            'east' => [$bounds ? 'required' : 'nullable', 'numeric', 'between:-180,180', 'required_with:south,north,west'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->any() && $this->filled('south') && (float) $this->input('south') > (float) $this->input('north')) {
                $validator->errors()->add('north', 'North must be greater than or equal to south.');
            }
        }];
    }
}
