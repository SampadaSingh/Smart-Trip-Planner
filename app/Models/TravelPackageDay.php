<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TravelPackageDay extends Model
{
    /** What the source normally states for a day. */
    public const EXPECTED = ['route_text' => 'route', 'description' => 'description', 'activity' => 'activity', 'distance_text' => 'distance',
        'duration_text' => 'travel time', 'altitude_m' => 'altitude', 'elevation_gain_m' => 'elevation gain',
        'elevation_loss_m' => 'elevation loss', 'accommodation' => 'accommodation', 'meals' => 'meals'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_order' => 'integer', 'day_number' => 'integer', 'distance_km' => 'float', 'duration_minutes' => 'integer',
            'altitude_m' => 'integer', 'unresolved_stops' => 'array', 'missing_fields' => 'array',
            'from_latitude' => 'float', 'from_longitude' => 'float', 'to_latitude' => 'float', 'to_longitude' => 'float',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TravelPackage::class, 'travel_package_id');
    }

    /** @return list<string> Readable names of the values the source left out. */
    public function missingLabels(): array
    {
        return array_values(array_intersect_key(self::EXPECTED, array_flip($this->missing_fields ?? [])));
    }
}
