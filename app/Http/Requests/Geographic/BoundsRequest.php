<?php

namespace App\Http\Requests\Geographic;

use Illuminate\Validation\Validator;

class BoundsRequest extends PlaceSearchRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'south' => ['required', 'numeric', 'between:-90,90'],
            'north' => ['required', 'numeric', 'between:-90,90', 'gte:south'],
            'west' => ['required', 'numeric', 'between:-180,180'],
            'east' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $width = (float) $this->east - (float) $this->west;
            if ($width < 0) {
                $width += 360;
            }
            if ($width * ((float) $this->north - (float) $this->south) > config('geographic.max_bbox_area', 1) || $width > 5 || (float) $this->north - (float) $this->south > 5) {
                $validator->errors()->add('bounds', 'Zoom in to search a smaller map area.');
            }
        }];
    }
}
