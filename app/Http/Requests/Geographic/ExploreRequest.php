<?php

namespace App\Http\Requests\Geographic;

class ExploreRequest extends LocalPlaceSearchRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'catalog' => ['nullable', 'in:sources,attractions'],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'category_id' => ['nullable', 'integer', 'exists:attraction_categories,id'],
        ]);
    }
}
