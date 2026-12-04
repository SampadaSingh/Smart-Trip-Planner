<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceMedia extends Model
{
    protected $table = 'place_media';

    protected $fillable = [
        'attraction_id',
        'destination_id',
        'media_type',
        'source_url',
        'local_thumbnail_path',
        'local_storage_permitted',
        'license',
        'license_url',
        'creator_name',
        'attribution_text',
        'provider',
        'provider_id',
        'retrieved_at',
        'verified_at',
        'verified_by_user_id',
        'is_primary',
        'is_active',
        'caption',
        'alt_text',
    ];

    protected function casts(): array
    {
        return [
            'local_storage_permitted' => 'boolean',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'retrieved_at' => 'datetime',
            'verified_at' => 'date',
        ];
    }

    public function attraction(): BelongsTo
    {
        return $this->belongsTo(Attraction::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function displayUrl(): ?string
    {
        if ($this->local_storage_permitted && filled($this->local_thumbnail_path)) {
            return asset($this->local_thumbnail_path);
        }

        return in_array(strtolower((string) parse_url($this->source_url, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $this->source_url
            : null;
    }

    public function formattedAttribution(): string
    {
        if (filled($this->attribution_text)) {
            return $this->attribution_text;
        }

        return sprintf('%s (%s · %s)', $this->creator_name, $this->license, $this->provider);
    }
}
