<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Validation\Rule;

class NearbyPlacesRequest extends PlaceSearchRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius' => ['required', 'integer', Rule::in([500, 1000, 2000, 5000, 10000, 25000])],
        ]);
    }
}
