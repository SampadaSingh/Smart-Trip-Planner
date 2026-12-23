<?php

namespace App\Http\Requests\Traveler;

use App\Services\TravelPackages\VisitorType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->user()) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('preferred_currency'))) {
            $this->merge(['preferred_currency' => strtoupper($this->input('preferred_currency'))]);
        }

        if ($this->boolean('interests_present') && ! $this->exists('interests')) {
            $this->merge(['interests' => []]);
        }

        // Blank weights in the full HTML form mean an unselected interest.
        // Keep malformed rows so validation rejects them instead of hiding them.
        if (is_array($this->input('interests'))) {
            $this->merge(['interests' => array_values(array_filter(
                $this->input('interests'),
                fn ($row) => ! (is_array($row) && array_key_exists('weight', $row)
                    && in_array($row['weight'], ['', null], true)),
            ))]);
        }
    }

    public function rules(): array
    {
        $emailChanged = $this->input('email') !== $this->user()->email;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'nationality' => ['sometimes', 'required', Rule::in(array_keys(VisitorType::OPTIONS))],
            'phone' => ['nullable', 'string', 'max:30'],
            'preferred_currency' => ['required', 'string', Rule::in(array_keys(config('travel.currencies')))],
            'default_travel_pace' => ['required', Rule::in(['relaxed', 'balanced', 'packed'])],
            'indoor_outdoor_preference' => ['required', Rule::in(['indoor', 'outdoor', 'mixed'])],
            'preferred_trek_difficulty' => ['sometimes', 'nullable', Rule::in(['easy', 'moderate', 'hard'])],
            'current_password' => Rule::when($emailChanged, ['required', 'string', 'current_password:web'], ['exclude']),
            'default_transport_mode_id' => ['sometimes', 'nullable', 'integer', Rule::exists('transport_modes', 'id')->where(fn ($query) => $query->where('is_active', true)
                ->where(fn ($query) => $query->whereIn('routing_profile', config('geographic.osrm.profiles', []))
                    ->orWhere(fn ($query) => $query->whereNull('routing_profile')->whereBetween('estimated_speed_kph', [1, 120])->whereBetween('distance_factor', [1, 3]))))],
            'interests' => ['sometimes', 'array', 'max:50'],
            'interests_present' => ['sometimes', 'boolean'],
            'interests.*' => ['array:tag_id,weight'],
            'interests.*.tag_id' => ['required', 'integer', 'distinct', Rule::exists('interest_tags', 'id')->where('is_active', true)],
            'interests.*.weight' => ['required', 'numeric', 'between:0,1', 'decimal:0,4'],
        ];
    }
}
