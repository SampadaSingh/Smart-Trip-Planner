<?php

namespace App\Http\Requests\Traveler;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TripStopsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('trip'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('stops_present') && ! $this->exists('stops')) {
            $this->merge(['stops' => []]);
        }
    }

    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'], 'trip_id' => ['prohibited'],
            'input_revision' => ['required', 'integer', 'min:1'],
            'stops' => ['present', 'array', 'max:50'],
            'stops.*' => ['array:attraction_id,preference_type,is_selected,visit_date'],
            'stops.*.visit_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'stops.*.attraction_id' => ['required', 'integer', 'distinct', Rule::exists('attractions', 'id')],
            'stops.*.preference_type' => ['required', Rule::in(['must_visit', 'preferred', 'excluded'])],
            'stops.*.is_selected' => ['required', 'boolean'],
        ];
    }
}
