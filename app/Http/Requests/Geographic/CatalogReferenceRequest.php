<?php

namespace App\Http\Requests\Geographic;

use App\Services\Planning\ReferenceCatalogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CatalogReferenceRequest extends FormRequest
{
    private ?Model $reference = null;

    public function kind(): string
    {
        return $this->route('kind') ?? 'categories';
    }

    public function record(): ?Model
    {
        $class = ReferenceCatalogService::model($this->kind());

        return $this->route('reference') ? ($this->reference ??= $class::findOrFail($this->route('reference'))) : null;
    }

    public function authorize(): bool
    {
        return $this->user()?->can($this->record() ? 'update' : 'create', $this->record() ?? ReferenceCatalogService::model($this->kind())) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper($this->input('currency'))]);
        }
    }

    public function rules(): array
    {
        if ($this->kind() === 'transport-rates') {
            $money = ['nullable', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'];

            return [
                'transport_mode_id' => ['required', 'integer', 'exists:transport_modes,id'],
                'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
                'rate_method' => ['required', Rule::in(['fixed', 'per_km', 'base_plus_per_km', 'per_person'])],
                'base_fare' => ['required_if:rate_method,fixed,base_plus_per_km,per_person', ...$money],
                'rate_per_km' => ['required_if:rate_method,per_km,base_plus_per_km', ...$money],
                'minimum_fare' => $money,
                'currency' => ['required', Rule::in(array_keys(config('travel.currencies')))],
                'fare_basis' => ['required', Rule::in(['per_person', 'per_vehicle'])],
                'cost_kind' => ['sometimes', Rule::in(['free', 'operating', 'passenger_fare', 'rental'])],
                'is_estimate' => ['sometimes', 'boolean'],
                'fuel_price_per_liter' => $money,
                'fuel_liters_per_100km' => ['nullable', 'numeric', 'gt:0', 'lte:100'],
                'capacity_per_vehicle' => ['nullable', 'integer', 'min:1', 'max:100'],
                'effective_from' => ['required', 'date_format:Y-m-d'],
                'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
                'verified_at' => ['nullable', 'required_if:is_active,1,true', 'date_format:Y-m-d', 'before_or_equal:today'],
                'source_notes' => ['nullable', 'required_if:is_active,1,true', 'string', 'max:5000'],
                'is_active' => ['required', 'boolean'],
            ];
        }
        $class = ReferenceCatalogService::model($this->kind());
        $table = (new $class)->getTable();
        $code = $this->kind() === 'transport-modes' ? 'mode_code' : 'slug';

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique($table, 'name')->ignore($this->record()?->id)],
            $code => ['required', 'string', 'max:'.($code === 'slug' ? 120 : 50), 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', Rule::unique($table, $code)->ignore($this->record()?->id)],
            'description' => ['nullable', 'string', 'max:'.($code === 'mode_code' ? 255 : 5000)],
            'is_active' => ['sometimes', 'boolean'],
            'routing_profile' => $code === 'mode_code' ? ['sometimes', 'nullable', Rule::in(config('geographic.osrm.profiles', []))] : ['prohibited'],
            'speed_min_kph' => $code === 'mode_code' ? ['nullable', 'numeric', 'gt:0', 'lte:200'] : ['prohibited'],
            'speed_max_kph' => $code === 'mode_code' ? ['nullable', 'numeric', 'gt:0', 'lte:200', 'gte:speed_min_kph'] : ['prohibited'],
            'estimated_speed_kph' => $code === 'mode_code' ? ['nullable', 'numeric', 'between:1,120'] : ['prohibited'],
            'distance_factor' => $code === 'mode_code' ? ['nullable', 'numeric', 'between:1,3'] : ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->any()) {
                return;
            }
            if ($this->kind() === 'transport-modes'
                && (($this->input('estimated_speed_kph') !== null) !== ($this->input('distance_factor') !== null))) {
                $validator->errors()->add('estimated_speed_kph', 'Set both estimate speed and distance factor, or leave both blank.');
            }
            if ($this->kind() === 'transport-rates' && $this->input('rate_method') === 'per_person' && $this->input('fare_basis') !== 'per_person') {
                $validator->errors()->add('fare_basis', 'A per-person rate must use the per-person fare basis.');
            }
            if ($this->kind() === 'transport-rates') {
                $fuelPrice = $this->input('fuel_price_per_liter');
                $consumption = $this->input('fuel_liters_per_100km');
                if (($fuelPrice !== null) !== ($consumption !== null)) {
                    $validator->errors()->add('fuel_price_per_liter', 'Set both fuel price and fuel consumption, or leave both blank.');
                }
                if ($fuelPrice !== null && ($this->input('rate_method') !== 'per_km' || $this->input('fare_basis') !== 'per_vehicle')) {
                    $validator->errors()->add('rate_method', 'Fuel operating costs must use a per-vehicle distance rate.');
                }
                if ($this->input('capacity_per_vehicle') !== null && $this->input('fare_basis') !== 'per_vehicle') {
                    $validator->errors()->add('capacity_per_vehicle', 'Vehicle capacity applies only to per-vehicle prices.');
                }
                if ($this->input('rate_method') === 'per_km' && (float) $this->input('base_fare', 0) !== 0.0) {
                    $validator->errors()->add('base_fare', 'Use base plus per kilometre when a nonzero base fare applies.');
                }
                if (in_array($this->input('rate_method'), ['fixed', 'per_person'], true) && (float) $this->input('rate_per_km', 0) !== 0.0) {
                    $validator->errors()->add('rate_per_km', 'A fixed or per-person fare cannot also include a kilometre rate.');
                }
            }
        }];
    }
}
