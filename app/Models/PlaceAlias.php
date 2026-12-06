<?php

namespace App\Models;

use App\Services\Geographic\PlaceNameNormalizer;
use Illuminate\Database\Eloquent\Model;

class PlaceAlias extends Model
{
    public const ENTITY_TYPES = ['destination', 'attraction'];

    public const ALIAS_TYPES = ['official', 'canonical', 'alternate', 'local', 'transliteration', 'osm_name'];

    protected $fillable = [
        'entity_type',
        'entity_id',
        'alias',
        'normalized_alias',
        'transliteration_key',
        'locale',
        'alias_type',
        'source_provider',
        'is_preferred',
        'is_reviewed',
    ];

    protected function casts(): array
    {
        return [
            'is_preferred' => 'boolean',
            'is_reviewed' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PlaceAlias $alias): void {
            $normalizer = app(PlaceNameNormalizer::class);
            $alias->alias = $normalizer->normalizeWhitespace($alias->alias);
            $alias->normalized_alias = $normalizer->normalizeForComparison($alias->alias);
            $alias->transliteration_key = $normalizer->transliterationKey($alias->alias);
        });
    }
}
