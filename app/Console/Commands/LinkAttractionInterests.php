<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\InterestTag;
use App\Services\Geographic\GeographicCatalogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Links catalog attractions to the traveler interests they suit, so chosen interests affect ranking.
 * Only adds missing links: existing weights stay, and attractions whose tags an administrator reviewed are skipped.
 */
class LinkAttractionInterests extends Command
{
    protected $signature = 'catalog:link-interests {--dry-run : List the links without writing anything}';

    protected $description = 'Link attractions to matching traveler interests by category and name';

    /** Attraction category slug => interest slug => weight. */
    private const CATEGORIES = [
        'cave' => ['nature-and-scenery' => 0.8, 'adventure-and-thrill' => 0.6],
        'heritage' => ['cultural-heritage' => 0.9, 'history-and-architecture' => 0.8],
        'lake' => ['lakes-and-boating' => 0.9, 'nature-and-scenery' => 0.8],
        'museum' => ['history-and-architecture' => 0.9, 'cultural-heritage' => 0.6],
        'park' => ['relaxation-and-wellness' => 0.6, 'nature-and-scenery' => 0.5],
        'parks-and-gardens' => ['relaxation-and-wellness' => 0.8, 'nature-and-scenery' => 0.5],
        'temple' => ['spiritual-pilgrimage' => 0.9, 'cultural-heritage' => 0.6],
        'viewpoint' => ['nature-and-scenery' => 0.9, 'photography' => 0.8],
    ];

    /** Places their category describes poorly; these replace the category's links. */
    private const REPLACE = [
        'Chyasilin Mandap' => ['cultural-heritage' => 0.9, 'history-and-architecture' => 0.8],
        'Davis Falls' => ['nature-and-scenery' => 0.9, 'photography' => 0.5],
        'Natural History Museum of Nepal' => ['nature-and-scenery' => 0.6, 'wildlife-and-safari' => 0.5],
        'Nepal Olympic Museum' => ['history-and-architecture' => 0.6],
        'Banke National Park' => ['wildlife-and-safari' => 0.9, 'nature-and-scenery' => 0.8],
        'Chitwan National Park' => ['wildlife-and-safari' => 1.0, 'nature-and-scenery' => 0.8, 'adventure-and-thrill' => 0.6],
        'Shivapuri Nagarjun National Park' => ['nature-and-scenery' => 0.9, 'trekking-and-hiking' => 0.8, 'wildlife-and-safari' => 0.6],
    ];

    /** Interests added to the category's links. */
    private const EXTRA = [
        'Gupteshwor Mahadev Cave' => ['spiritual-pilgrimage' => 0.7],
        'Asan' => ['shopping-and-local-markets' => 0.9],
        'Indra Chowk' => ['shopping-and-local-markets' => 0.9],
        'Basantapur Durbar Square' => ['photography' => 0.6],
        'Bhaktapur Durbar Square' => ['photography' => 0.6],
        'Phewa Lake' => ['photography' => 0.6, 'relaxation-and-wellness' => 0.6],
        'Begnas Lake' => ['relaxation-and-wellness' => 0.6],
        'Panchase Lake' => ['trekking-and-hiking' => 0.7],
        'Boudhanath' => ['history-and-architecture' => 0.7, 'photography' => 0.6],
        'Swayambhunath' => ['history-and-architecture' => 0.7, 'photography' => 0.6],
        'Changu Narayan Temple' => ['history-and-architecture' => 0.8],
        'Nyatapola Temple' => ['history-and-architecture' => 0.8],
        'Kasthamandap' => ['history-and-architecture' => 0.8],
        'Krishna Mandir' => ['history-and-architecture' => 0.8],
        'Kumbheshwar Temple' => ['history-and-architecture' => 0.7],
        'Taleju Temple' => ['history-and-architecture' => 0.7],
        'Janaki Mandir' => ['history-and-architecture' => 0.7],
    ];

    public function handle(GeographicCatalogService $catalog): int
    {
        $tags = InterestTag::where('is_active', true)->pluck('id', 'slug');
        if ($tags->isEmpty()) {
            $this->error('No active interests. Run: php artisan db:seed --class=InterestTagSeeder');

            return self::FAILURE;
        }

        $existing = DB::table('attraction_tags')->get()->mapWithKeys(fn ($row) => [$row->attraction_id.':'.$row->tag_id => true]);
        $rows = [];
        $reviewed = $unmatched = $linked = 0;
        foreach (Attraction::with('category')->where('is_active', true)->orderBy('id')->get() as $place) {
            if (in_array('tags', $place->curated_fields ?? [], true)) {
                $reviewed++;

                continue;
            }
            $interests = self::REPLACE[$place->name]
                ?? (self::CATEGORIES[$place->category?->slug] ?? []) + (self::EXTRA[$place->name] ?? []);
            $new = [];
            foreach ($interests as $slug => $weight) {
                if (isset($tags[$slug]) && ! isset($existing[$place->id.':'.$tags[$slug]])) {
                    $new[$slug] = $weight;
                    $rows[] = ['attraction_id' => $place->id, 'tag_id' => $tags[$slug], 'weight' => $weight];
                }
            }
            $unmatched += $interests === [] ? 1 : 0;
            if ($new) {
                $linked++;
                $this->line($place->name.': '.implode(', ', array_keys($new)), null, 'v');
            }
        }

        if (! $this->option('dry-run') && $rows) {
            DB::transaction(function () use ($rows) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('attraction_tags')->insertOrIgnore($chunk);
                }
            });
            $catalog->invalidate();
        }
        $this->info(($this->option('dry-run') ? 'Would add ' : 'Added ').count($rows)." links to {$linked} attractions. "
            ."Skipped: {$reviewed} with reviewed tags, {$unmatched} with no matching rule.");

        return self::SUCCESS;
    }
}
