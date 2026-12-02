<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromoteSourcePlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active && $this->user()?->hasRole('admin');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],
            'destination_id' => ['required', 'integer', Rule::exists('destinations', 'id')->where('is_active', true)],
            'category_id' => ['required', 'integer', Rule::exists('attraction_categories', 'id')->where('is_active', true)],
            'reviewed' => ['accepted'],
        ];
    }
}
