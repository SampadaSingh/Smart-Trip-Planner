<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoutingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'array', 'min:2', 'max:'.config($this->routeIs('api.routes.matrix') ? 'geographic.max_matrix_points' : 'geographic.max_route_points', 10)],
            'points.*' => ['required', 'array:latitude,longitude,id'],
            'points.*.id' => ['sometimes', function (string $attribute, mixed $value, \Closure $fail) {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 100) {
                    $fail('Each location identifier must be text or an integer of at most 100 characters.');
                }
            }],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'profile' => ['required', 'string', Rule::in(config('geographic.preview_profiles', ['driving', 'walking']))],
        ];
    }
}
