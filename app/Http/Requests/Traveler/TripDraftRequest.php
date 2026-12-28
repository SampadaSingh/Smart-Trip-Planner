<?php

namespace App\Http\Requests\Traveler;

use App\Models\Destination;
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

    /** "Save as draft" keeps unfinished planning, so only what a trip row cannot do without is required. */
    private function savingDraft(): bool
    {
        return $this->boolean('save_draft');
    }

    private function guided(): bool
    {
        return $this->boolean('guided_create') && ! $this->route('trip');
    }

    protected function prepareForValidation(): void
    {
        if ($this->savingDraft() && is_array($this->input('destination_ids'))) {
            $this->merge(['destination_ids' => array_values(array_filter($this->input('destination_ids'), fn ($id) => $id !== '' && $id !== null))]);
        }
        if ($this->boolean('guided_create') && ! $this->route('trip')) {
            $ids = $this->input('destination_ids');
            $destinationId = is_array($ids) && isset($ids[0]) && is_scalar($ids[0])
                && preg_match('/^[1-9][0-9]*$/D', (string) $ids[0]) ? (int) $ids[0] : null;
            $destination = $destinationId ? Destination::find($destinationId) : null;
            $restDays = $this->boolean('rest_days_enabled') ? $this->input('rest_days') : [];
            $this->merge([
                'title' => filled($this->input('title')) ? $this->input('title')
                    : ($destination ? $destination->name.' trip' : ($this->savingDraft() ? 'Untitled trip' : '')),
                'trip_type' => 'city', 'timezone' => 'Asia/Kathmandu', 'budget_currency' => 'NPR',
                'budget_flexibility' => 'flexible', 'travel_pace' => 'balanced',
                'indoor_outdoor_preference' => 'mixed',
                'interests' => is_array($this->input('interest_tag_ids'))
                    ? array_map(fn ($id) => ['tag_id' => $id, 'weight' => '1.0000'], $this->input('interest_tag_ids')) : [],
                'days' => is_array($restDays) ? array_map(fn ($date) => [
                    'date' => $date, 'starts_at' => $this->input('daily_start_time'),
                    'ends_at' => $this->input('daily_end_time'), 'is_rest_day' => true,
                ], $restDays) : [],
            ]);
        }
        // The edit form sends ticked tags only; they are weighted equally.
        if ($this->route('trip') && is_array($this->input('interest_tag_ids'))) {
            $this->merge(['interests' => array_map(fn ($id) => ['tag_id' => $id, 'weight' => '1.0000'], array_values($this->input('interest_tag_ids')))]);
        }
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
        $guided = $this->guided() && ! $this->savingDraft();
        $guidedCodes = ['public-bus', 'sumo-jeep', 'kathmandu-day-taxi', 'private-car', 'motorcycle-scooter', 'bicycle', 'walking'];
        $rules = [
            'user_id' => ['prohibited'], 'status' => ['prohibited'], 'trip_id' => ['prohibited'],
            'input_revision' => $this->route('trip') ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'details_token' => $this->route('trip') ? ['sometimes', 'string', 'size:40'] : ['prohibited'],
            'guided_create' => $this->route('trip') ? ['prohibited'] : ['sometimes', 'boolean'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'save_draft' => ['sometimes', 'boolean'],
            'trip_type' => ['required', Rule::in(['city', 'intercity', 'hiking', 'trekking'])],
            'trekking_route_id' => [Rule::requiredIf(in_array($this->input('trip_type'), ['hiking', 'trekking'], true)), 'nullable', 'integer',
                Rule::exists('trekking_routes', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone:all'],
            'traveler_count' => ['required', 'integer', 'between:1,100'],
            'traveler_type' => [$guided ? 'required' : 'nullable', Rule::in(['solo', 'couple', 'friends', 'family', 'group'])],
            'primary_transport_mode_id' => [$guided ? 'required' : 'nullable', 'integer', Rule::exists('transport_modes', 'id')->where(fn ($q) => $q->where('is_active', true)->when($guided, fn ($q) => $q->whereIn('mode_code', $guidedCodes)))],
            'budget_amount' => [$guided ? 'required' : 'nullable', 'numeric', 'decimal:0,2', $guided ? 'between:1,1000000' : 'between:0,9999999999.99'],
            'budget_currency' => ['sometimes', 'required', Rule::in(array_keys(config('travel.currencies')))],
            'budget_flexibility' => ['required', Rule::in(['strict', 'flexible'])],
            'travel_pace' => ['sometimes', 'required', Rule::in(['relaxed', 'balanced', 'packed'])],
            'indoor_outdoor_preference' => ['sometimes', 'required', Rule::in(['indoor', 'outdoor', 'mixed'])],
            'route_type' => ['required', Rule::in(['open', 'return_to_start'])],
            'daily_start_time' => ['required', 'date_format:H:i'],
            'daily_end_time' => ['required', 'date_format:H:i', 'after:daily_start_time'],
            'destination_ids' => [$guided ? 'required' : 'sometimes', 'array', 'max:20'],
            'destination_ids.*' => ['required', 'integer', 'distinct', Rule::exists('destinations', 'id')->where('is_active', true)],
            'transport_mode_ids' => [$guided ? 'required' : 'sometimes', 'array', $guided ? 'min:1' : 'max:20', 'max:20'],
            'transport_mode_ids.*' => ['required', 'integer', 'distinct', Rule::exists('transport_modes', 'id')->where(fn ($q) => $q->where('is_active', true)
                ->when($guided, fn ($q) => $q->whereIn('mode_code', $guidedCodes))
                ->where(fn ($q) => $q->whereIn('routing_profile', config('geographic.osrm.profiles', []))
                    ->orWhere(fn ($q) => $q->whereNull('routing_profile')->whereBetween('estimated_speed_kph', [1, 120])->whereBetween('distance_factor', [1, 3]))))],
            'interest_tag_ids' => ['sometimes', 'array', 'max:50'],
            'interest_tag_ids.*' => ['integer', 'distinct', Rule::exists('interest_tags', 'id')->where('is_active', true)],
            'interests' => [$guided ? 'required' : 'sometimes', 'array', $guided ? 'min:1' : 'max:50', 'max:50'],
            'interests.*' => ['array:tag_id,weight'],
            'interests.*.tag_id' => ['required', 'integer', 'distinct', Rule::exists('interest_tags', 'id')->where('is_active', true)],
            'interests.*.weight' => ['required', 'numeric', 'decimal:0,4', 'between:0,1'],
            'days' => ['sometimes', 'array', 'max:90'],
            'days.*' => ['array:date,starts_at,ends_at,is_rest_day'],
            'days.*.date' => ['required', 'date_format:Y-m-d', 'distinct', 'after_or_equal:start_date', 'before_or_equal:end_date'],
            'days.*.starts_at' => ['required', 'date_format:H:i'],
            'days.*.ends_at' => ['required', 'date_format:H:i', 'after:days.*.starts_at'],
            'days.*.is_rest_day' => ['required', 'boolean'],
            'rest_days_enabled' => ['sometimes', 'boolean'],
            'rest_days' => ['sometimes', 'array', 'max:'.config('planner.max_days')],
            'rest_days.*' => ['date_format:Y-m-d', 'distinct', 'after_or_equal:start_date', 'before_or_equal:end_date'],
        ];
        foreach (['start', 'end'] as $end) {
            $rules[$end.'_location_text'] = [$guided && $end === 'start' ? 'required' : 'nullable', 'string', 'max:180'];
            $requiredLocation = $guided && ($end === 'start' || filled($this->input('end_location_text'))) && $this->input('route_type') !== 'return_to_start';
            if ($guided && $end === 'start') {
                $requiredLocation = true;
            }
            $rules[$end.'_latitude'] = [$requiredLocation ? 'required' : 'nullable', 'required_with:'.$end.'_longitude', 'numeric', 'between:-90,90', 'decimal:0,7'];
            $rules[$end.'_longitude'] = [$requiredLocation ? 'required' : 'nullable', 'required_with:'.$end.'_latitude', 'numeric', 'between:-180,180', 'decimal:0,7'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // Only a draft may sit in the past; anything else would drop straight into History.
            if (! $this->savingDraft() && ! $validator->errors()->hasAny(['start_date', 'end_date', 'timezone'])
                && $this->input('end_date') < now($this->input('timezone'))->toDateString()) {
                $validator->errors()->add('end_date', 'These dates have passed. Choose an end date of today or later, or save it as a draft.');
            }
            if (! $validator->errors()->hasAny(['start_date', 'end_date'])
                && Carbon::parse($this->input('start_date'))->diffInDays(Carbon::parse($this->input('end_date'))) > 89) {
                $validator->errors()->add('end_date', 'A trip draft supports at most 90 days.');
            }
            if ($this->guided() && ! $this->savingDraft()) {
                if (! $validator->errors()->hasAny(['start_date', 'end_date', 'destination_ids', 'rest_days'])) {
                    $planningDays = Carbon::parse($this->input('start_date'))->diffInDays(Carbon::parse($this->input('end_date'))) + 1
                        - count(is_array($this->input('days')) ? $this->input('days') : []);
                    if (count((array) $this->input('destination_ids')) > max(1, $planningDays)) {
                        $validator->errors()->add('destination_ids', 'Allow at least one sightseeing day for each destination.');
                    }
                }
                $selectedModes = array_filter((array) $this->input('transport_mode_ids', []), 'is_scalar');
                if (! in_array((string) $this->input('primary_transport_mode_id'), array_map('strval', $selectedModes), true)) {
                    $validator->errors()->add('primary_transport_mode_id', 'Choose a planning mode from your selected transport modes.');
                }
                if (in_array((string) $this->input('traveler_type'), ['solo', 'couple'], true)
                    && (($this->input('traveler_type') === 'solo' && (int) $this->input('traveler_count') !== 1)
                        || ($this->input('traveler_type') === 'couple' && (int) $this->input('traveler_count') !== 2))) {
                    $validator->errors()->add('traveler_count', 'Solo trips require one traveller; couple trips require two.');
                }
                if (! $validator->errors()->hasAny(['start_date', 'end_date'])
                    && Carbon::parse($this->input('start_date'))->diffInDays(Carbon::parse($this->input('end_date'))) >= config('planner.max_days')) {
                    $validator->errors()->add('end_date', 'Choose at most '.config('planner.max_days').' calendar days to generate an itinerary.');
                }
                if ($this->boolean('rest_days_enabled') && (! is_array($this->input('rest_days')) || count($this->input('rest_days')) === 0)) {
                    $validator->errors()->add('rest_days', 'Select at least one rest date or turn rest days off.');
                }
                if (! $validator->errors()->hasAny(['start_date', 'end_date', 'rest_days'])
                    && is_array($this->input('rest_days'))
                    && count($this->input('rest_days')) >= Carbon::parse($this->input('start_date'))->diffInDays(Carbon::parse($this->input('end_date'))) + 1) {
                    $validator->errors()->add('rest_days', 'Keep at least one day available for sightseeing.');
                }
            }
        }];
    }
}
