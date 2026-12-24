<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A price per person for Nepali travellers that an administrator entered or imported. */
class TravelPackageLocalPrice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['min_npr' => 'integer', 'max_npr' => 'integer', 'checked_on' => 'date'];
    }

    /** @return array<string, list<mixed>> one row of the admin form or the CSV file */
    public static function rules(): array
    {
        return [
            'min_npr' => ['required', 'integer', 'between:1,10000000'],
            'max_npr' => ['nullable', 'integer', 'gte:min_npr', 'max:10000000'],
            'source_name' => ['required', 'string', 'max:180'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
