<?php

namespace App\Http\Requests\Traveler;

use App\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TripDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('trip') ? $this->user()->can('update', $this->route('trip')) : $this->user()->can('create', Trip::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('route_type') === 'return_to_start') {
            $this->merge(['end_location_text' => null, 'end_latitude' => null, 'end_longitude' => null]);
        }
        foreach (['interests', 'transport_mode_ids', 'destination_ids', 'days'] as $field) {
            if ($this->boolean($field.'_present') && ! $this->exists($field)) {
                $this->merge([$field => []]);
            }
        }
        if (is_array($this->input('interests'))) {
            $this->merge(['interests' => array_values(array_filter($this->input('interests'), fn ($row) => ! (is_array($row) && array_key_exists('weight', $row) && in_array($row['weight'], ['', null], true))))]);
        }
        if (is_array($this->input('transport_mode_ids'))) {
            $this->merge(['transport_mode_ids' => array_values(array_filter($this->input('transport_mode_ids'), fn ($id) => $id !== '' && $id !== null))]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'user_id' => ['prohibited'], 'status' => ['prohibited'], 'trip_id' => ['prohibited'],
            'input_revision' => $this->route('trip') ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'title' => ['required', 'string', 'max:180'],
            'trip_type' => ['required', Rule::in(['city', 'intercity', 'hiking', 'trekking'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone:all'],
            'traveler_count' => ['required', 'integer', 'between:1,100'],
            'budget_amount' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
            'budget_currency' => ['sometimes', 'required', Rule::in(array_keys(config('travel.currencies')))],
            'budget_flexibility' => ['required', Rule::in(['strict', 'flexible'])],
            'travel_pace' => ['sometimes', 'required', Rule::in(['relaxed', 'balanced', 'packed'])],
            'indoor_outdoor_preference' => ['sometimes', 'required', Rule::in(['indoor', 'outdoor', 'mixed'])],
            'route_type' => ['required', Rule::in(['open', 'return_to_start'])],
            'daily_start_time' => ['required', 'date_format:H:i'],
            'daily_end_time' => ['required', 'date_format:H:i', 'after:daily_start_time'],
            'destination_ids' => ['sometimes', 'array', 'max:20'],
            'destination_ids.*' => ['required', 'integer', 'distinct', Rule::exists('destinations', 'id')->where('is_active', true)],
            'transport_mode_ids' => ['sometimes', 'array', 'max:20'],
            'transport_mode_ids.*' => ['required', 'integer', 'distinct', Rule::exists('transport_modes', 'id')->where(fn ($q) => $q->where('is_active', true)
                ->where(fn ($q) => $q->whereIn('routing_profile', config('geographic.osrm.profiles', []))
                    ->orWhere(fn ($q) => $q->whereNull('routing_profile')->whereBetween('estimated_speed_kph', [1, 120])->whereBetween('distance_factor', [1, 3]))))],
            'interests' => ['sometimes', 'array', 'max:50'],
            'interests.*' => ['array:tag_id,weight'],
            'interests.*.tag_id' => ['required', 'integer', 'distinct', Rule::exists('interest_tags', 'id')->where('is_active', true)],
            'interests.*.weight' => ['required', 'numeric', 'decimal:0,4', 'between:0,1'],
            'days' => ['sometimes', 'array', 'max:90'],
            'days.*' => ['array:date,starts_at,ends_at,is_rest_day'],
            'days.*.date' => ['required', 'date_format:Y-m-d', 'distinct', 'after_or_equal:start_date', 'before_or_equal:end_date'],
            'days.*.starts_at' => ['required', 'date_format:H:i'],
            'days.*.ends_at' => ['required', 'date_format:H:i', 'after:days.*.starts_at'],
            'days.*.is_rest_day' => ['required', 'boolean'],
        ];
        foreach (['start', 'end'] as $end) {
            $rules[$end.'_location_text'] = ['nullable', 'string', 'max:180'];
            $rules[$end.'_latitude'] = ['nullable', 'required_with:'.$end.'_longitude', 'numeric', 'between:-90,90', 'decimal:0,7'];
            $rules[$end.'_longitude'] = ['nullable', 'required_with:'.$end.'_latitude', 'numeric', 'between:-180,180', 'decimal:0,7'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->hasAny(['start_date', 'end_date'])
                && Carbon::parse($this->input('start_date'))->diffInDays(Carbon::parse($this->input('end_date'))) > 89) {
                $validator->errors()->add('end_date', 'A trip draft supports at most 90 days.');
            }
        }];
    }
}
