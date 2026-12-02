<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InterestTag extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'is_active'];

    public function attractions(): BelongsToMany
    {
        return $this->belongsToMany(Attraction::class, 'attraction_tags', 'tag_id', 'attraction_id')->withPivot('weight');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
