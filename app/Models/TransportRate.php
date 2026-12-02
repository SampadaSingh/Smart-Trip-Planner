<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportRate extends Model
{
    protected $fillable = ['transport_mode_id', 'destination_id', 'rate_method', 'base_fare', 'rate_per_km', 'minimum_fare', 'currency', 'effective_from', 'effective_to', 'source_notes', 'is_active', 'fare_basis', 'verified_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'base_fare' => 'decimal:2', 'rate_per_km' => 'decimal:2', 'minimum_fare' => 'decimal:2', 'effective_from' => 'date', 'effective_to' => 'date', 'verified_at' => 'date'];
    }

    public function mode(): BelongsTo
    {
        return $this->belongsTo(TransportMode::class, 'transport_mode_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }
}
