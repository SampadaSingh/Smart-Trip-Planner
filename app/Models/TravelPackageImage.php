<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reference to a photo that stays on the source site, with the credit published there. */
class TravelPackageImage extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['source_order' => 'integer', 'day_number' => 'integer', 'is_primary' => 'boolean', 'local_storage_permitted' => 'boolean'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TravelPackage::class, 'travel_package_id');
    }

    public function creditText(): ?string
    {
        return $this->creator || $this->license ? ($this->creator ?? 'Creator not stated').' · '.($this->license ?? 'Licence not stated') : null;
    }
}
