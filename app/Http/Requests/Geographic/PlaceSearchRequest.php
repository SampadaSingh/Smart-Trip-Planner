<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Foundation\Http\FormRequest;

class PlaceSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'category_id' => ['nullable', 'integer', 'exists:attraction_categories,id'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
