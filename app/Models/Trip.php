<?php

namespace App\Models;

use App\Services\TripLifecycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trip extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'user_id',
        'destination_id', 'daily_start_time', 'daily_end_time', 'traveler_count',
        'budget_flexibility', 'travel_pace', 'traveler_type', 'primary_transport_mode_id',
        'title',
        'description',
        'trip_type',
        'trekking_route_id',
        'start_date',
        'end_date',
        'status',
        'budget_amount',
        'budget_currency',
        'timezone',
        'route_type',
        'start_location_text',
        'end_location_text',
        'start_latitude',
        'start_longitude',
        'end_latitude',
        'end_longitude',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'archived_at' => 'datetime',
            'budget_amount' => 'decimal:2',
            'input_revision' => 'integer',
            'start_latitude' => 'decimal:7',
            'start_longitude' => 'decimal:7',
            'end_latitude' => 'decimal:7',
            'end_longitude' => 'decimal:7',
        ];
    }

    /** One of the TripLifecycle constants. */
    public function state(): string
    {
        return app(TripLifecycle::class)->state($this);
    }

    public function scopeInState(Builder $query, string ...$states): Builder
    {
        return app(TripLifecycle::class)->filter($query, ...$states);
    }

    public function trekkingRoute(): BelongsTo
    {
        return $this->belongsTo(TrekkingRoute::class);
    }

    public function isTrekking(): bool
    {
        return in_array($this->trip_type, ['trekking', 'hiking'], true);
    }

    public function primaryDestination(): BelongsTo
    {
        return $this->belongsTo(Destination::class, 'destination_id');
    }

    public function destinations(): BelongsToMany
    {
        return $this->belongsToMany(Destination::class, 'trip_destinations')->withPivot('sequence')->orderByPivot('sequence');
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(InterestTag::class, 'trip_interests', 'trip_id', 'tag_id')->withPivot('importance_weight', 'preference_level');
    }

    public function transportModes(): BelongsToMany
    {
        return $this->belongsToMany(TransportMode::class, 'trip_transport_modes');
    }

    public function attractions(): BelongsToMany
    {
        return $this->belongsToMany(Attraction::class, 'trip_attraction_preferences')->withPivot('preference_type', 'is_selected', 'stop_order', 'visit_date')->orderByPivot('stop_order');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenseMembers(): HasMany
    {
        return $this->hasMany(TripExpenseMember::class);
    }
}
