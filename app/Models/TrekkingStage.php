<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrekkingStage extends Model
{
    public const MODES = ['walk', 'jeep', 'flight', 'rest'];

    public $timestamps = false;

    protected $fillable = [
        'trekking_route_id', 'stage_order', 'day_number', 'travel_mode', 'from_name', 'to_name',
        'from_latitude', 'from_longitude', 'to_latitude', 'to_longitude', 'from_place_id', 'to_place_id',
        'distance_km', 'walking_duration_minutes', 'elevation_gain_m', 'elevation_loss_m', 'difficulty',
        'max_altitude_m', 'overnight_altitude_m', 'rest_notes', 'water_notes', 'stage_notes',
        'geometry_json', 'geometry_source', 'source_name', 'source_url', 'last_verified_at',
        'title', 'description', 'activity', 'accommodation', 'meals',
    ];

    protected function casts(): array
    {
        return [
            'from_latitude' => 'float', 'from_longitude' => 'float',
            'to_latitude' => 'float', 'to_longitude' => 'float',
            'distance_km' => 'float',
            'walking_duration_minutes' => 'integer',
            'max_altitude_m' => 'integer',
            'overnight_altitude_m' => 'integer',
            'day_number' => 'integer',
            'stage_order' => 'integer',
            'geometry_json' => 'array',
            'last_verified_at' => 'date',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TrekkingRoute::class, 'trekking_route_id');
    }

    /** Line for the map: the stored walking path, or a straight line between the stage endpoints. */
    public function lineCoordinates(): array
    {
        $coordinates = $this->geometry_json['coordinates'] ?? null;
        if (is_array($coordinates) && count($coordinates) >= 2) {
            return $coordinates;
        }

        return [[$this->from_longitude, $this->from_latitude], [$this->to_longitude, $this->to_latitude]];
    }
}
