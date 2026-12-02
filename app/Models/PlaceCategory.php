<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlaceCategory extends Model
{
    protected $fillable = ['slug', 'name'];

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }
}
