<?php

namespace App\Http\Requests\Geographic;

use App\Models\Destination;
use App\Services\Geographic\NepalBoundaryValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DestinationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active && $this->user()?->hasRole('admin');
    }

    public function rules(): array
    {
        $destination = $this->route('destination');

        return [
            'name' => ['required', 'string', 'max:150'],
            'canonical_name' => ['nullable', 'string', 'max:180'],
            'destination_type' => ['required', Rule::in(Destination::DESTINATION_TYPES)],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'province' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', 'exists:destinations,id', ...($destination ? [Rule::notIn([$destination->id])] : [])],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'bbox_south' => ['nullable', 'numeric', 'between:-90,90'],
            'bbox_west' => ['nullable', 'numeric', 'between:-180,180'],
            'bbox_north' => ['nullable', 'numeric', 'between:-90,90'],
            'bbox_east' => ['nullable', 'numeric', 'between:-180,180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'best_season_notes' => ['nullable', 'string', 'max:2000'],
            'official_website' => ['nullable', 'url:http,https', 'max:500'],
            'authority_reference' => ['nullable', 'string', 'max:255'],
            'wikidata_id' => ['nullable', 'regex:/^Q\d+$/i', 'max:32'],
            'geonames_id' => ['nullable', 'integer', 'min:1'],
            'verification_source' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'source_license' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(Destination::STATUSES)],
            'readiness_status' => ['sometimes', Rule::in(Destination::READINESS_STATES)],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
            'confirm_outside_nepal' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $input = $this->all();
            if (array_key_exists('latitude', $input) !== array_key_exists('longitude', $input)) {
                $validator->errors()->add(array_key_exists('latitude', $input) ? 'longitude' : 'latitude', 'Submit both coordinate fields, or omit both. Both may be empty to clear the location.');

                return;
            }
            if ($validator->errors()->any()) {
                return;
            }
            if (strtoupper((string) ($input['country_code'] ?? '')) === 'NP'
                && isset($input['latitude'], $input['longitude'])
                && $input['latitude'] !== '' && $input['longitude'] !== ''
                && ! $this->boolean('confirm_outside_nepal')) {
                $boundary = app(NepalBoundaryValidator::class)->inspect((float) $input['latitude'], (float) $input['longitude']);
                if (! $boundary['within_tolerance']) {
                    $validator->errors()->add('latitude', sprintf('Coordinates (%s, %s) appear %.1f km outside Nepal bounds. Correct them or confirm outside-border placement.', $input['latitude'], $input['longitude'], $boundary['distance_to_nepal_km'] ?? 0));
                }
            }
        }];
    }
}
