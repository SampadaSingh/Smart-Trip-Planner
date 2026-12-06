<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportRouteFare extends Model
{
    protected $fillable = [
        'transport_mode_id', 'source_record_id', 'content_hash', 'origin', 'origin_key', 'destination',
        'destination_key', 'route_details', 'distance_km', 'previous_fare', 'normal_fare', 'deluxe_fare',
        'super_deluxe_fare', 'currency', 'fare_basis', 'evidence_type', 'validity_status', 'source_name',
        'source_url', 'source_notice_url', 'source_publication_date', 'effective_from', 'effective_to', 'last_verified_at', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'distance_km' => 'decimal:2', 'previous_fare' => 'decimal:2', 'normal_fare' => 'decimal:2',
            'deluxe_fare' => 'decimal:2', 'super_deluxe_fare' => 'decimal:2',
            'source_publication_date' => 'date', 'effective_from' => 'date', 'effective_to' => 'date',
            'last_verified_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function mode(): BelongsTo
    {
        return $this->belongsTo(TransportMode::class, 'transport_mode_id');
    }
}
