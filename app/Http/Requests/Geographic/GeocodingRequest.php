<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;

class GeocodingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return $this->routeIs('api.geocode.reverse') ? [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ] : ['q' => ['required', 'string', 'min:3', 'max:120']];
    }
}
