<?php

namespace App\Http\Requests\Geographic;

use App\Services\Planning\OpeningHoursService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAttractionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('fee_currency'))) {
            $this->merge(['fee_currency' => strtoupper($this->input('fee_currency'))]);
        }
        foreach (['tags', 'weekly_hours', 'date_exceptions'] as $field) {
            if ($this->boolean($field.'_present') && ! $this->exists($field)) {
                $this->merge([$field => []]);
            }
        }
        if (is_array($this->input('tags'))) {
            $this->merge(['tags' => array_values(array_filter($this->input('tags'), fn ($row) => ! (is_array($row) && array_key_exists('weight', $row) && in_array($row['weight'], [null, ''], true))))]);
        }
    }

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
            'opening_hours' => ['missing'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
            'phone' => ['nullable', 'string', 'max:100'],
            'estimated_visit_minutes' => ['nullable', 'integer', 'between:1,65535'],
            'entrance_fee' => ['nullable', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
            'fee_currency' => ['sometimes', 'required', Rule::in(array_keys(config('travel.currencies')))],
            'fee_basis' => ['sometimes', 'nullable', Rule::in(['per_person', 'per_group'])],
            'fee_source_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'duration_source_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'coordinate_source' => ['sometimes', 'nullable', Rule::in(['osm_node', 'osm_center', 'osm_point', 'osm_bbox_midpoint', 'administrator'])],
            'coordinate_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'coordinates_verified_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hours_status' => ['sometimes', Rule::in(['unknown', 'draft', 'reviewed'])],
            'hours_timezone' => ['sometimes', 'nullable', 'timezone'],
            'hours_source_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'hours_verified_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tags_present' => ['sometimes', 'boolean'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['array:tag_id,weight'],
            'tags.*.tag_id' => ['required', 'integer', 'distinct', 'exists:interest_tags,id'],
            'tags.*.weight' => ['required', 'numeric', 'between:0,1', 'decimal:0,4'],
            'weekly_hours_present' => ['sometimes', 'boolean'],
            'weekly_hours' => ['sometimes', 'array', 'max:56'],
            'weekly_hours.*' => ['array:day_of_week,opens_at,closes_at,is_closed,is_all_day,closes_next_day,notes'],
            'weekly_hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'weekly_hours.*.opens_at' => ['nullable', 'date_format:H:i'],
            'weekly_hours.*.closes_at' => ['nullable', 'date_format:H:i'],
            'weekly_hours.*.is_closed' => ['sometimes', 'boolean'],
            'weekly_hours.*.is_all_day' => ['sometimes', 'boolean'],
            'weekly_hours.*.closes_next_day' => ['sometimes', 'boolean'],
            'weekly_hours.*.notes' => ['nullable', 'string', 'max:255'],
            'date_exceptions_present' => ['sometimes', 'boolean'],
            'date_exceptions' => ['sometimes', 'array', 'max:100'],
            'date_exceptions.*' => ['array:exception_date,opens_at,closes_at,is_closed,is_all_day,closes_next_day,reason,source_url,verified_at'],
            'date_exceptions.*.exception_date' => ['required', 'date_format:Y-m-d'],
            'date_exceptions.*.opens_at' => ['nullable', 'date_format:H:i'],
            'date_exceptions.*.closes_at' => ['nullable', 'date_format:H:i'],
            'date_exceptions.*.is_closed' => ['sometimes', 'boolean'],
            'date_exceptions.*.is_all_day' => ['sometimes', 'boolean'],
            'date_exceptions.*.closes_next_day' => ['sometimes', 'boolean'],
            'date_exceptions.*.reason' => ['required', 'string', 'max:255'],
            'date_exceptions.*.source_url' => ['nullable', 'url:http,https', 'max:500'],
            'date_exceptions.*.verified_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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
            if ($validator->errors()->any()) {
                return;
            }
            $hours = app(OpeningHoursService::class);
            if (! array_intersect(['weekly_hours', 'date_exceptions', 'hours_status', 'hours_timezone', 'hours_source_notes', 'hours_verified_at'], array_keys($input))) {
                return;
            }
            [$weekly, $exceptions] = $hours->rows($this->route('attraction'));
            $weekly = $input['weekly_hours'] ?? $weekly;
            $exceptions = $input['date_exceptions'] ?? $exceptions;
            foreach ($hours->validationErrors($weekly, $exceptions) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
            $place = clone $this->route('attraction');
            $place->fill(array_intersect_key($input, array_flip(['hours_status', 'hours_timezone', 'hours_source_notes', 'hours_verified_at'])));
            foreach ($hours->reviewErrors($place, $weekly, $exceptions) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }
}
