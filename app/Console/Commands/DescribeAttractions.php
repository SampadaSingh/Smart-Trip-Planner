<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Services\Geographic\GeographicCatalogService;
use Illuminate\Console\Command;

/**
 * Applies the written visitor descriptions in database/data to this database. A description that somebody
 * has since typed by hand is left alone unless --replace is given.
 */
class DescribeAttractions extends Command
{
    protected $signature = 'catalog:describe-attractions
        {--replace : Also overwrite descriptions that differ from the written ones}
        {--dry-run : Show what would change and write nothing}';

    protected $description = 'Add the written visitor descriptions to catalog attractions';

    public function handle(GeographicCatalogService $catalog): int
    {
        $written = $skipped = 0;
        foreach (require database_path('data/attraction_descriptions.php') as $id => [$name, $description]) {
            $place = Attraction::find($id);
            // Ids differ between databases, so the name has to match too.
            if ($place?->name !== $name) {
                $place = Attraction::where('name', $name)->limit(2)->get();
                $place = $place->count() === 1 ? $place->first() : null;
            }
            $current = $place?->getRawOriginal('description');
            if (! $place || $current === $description || (filled($current) && ! $this->option('replace'))) {
                $skipped++;

                continue;
            }
            $written++;
            if ($this->option('dry-run')) {
                continue;
            }
            // Curated fields are not overwritten by later imports.
            $place->description = $description;
            $place->curated_fields = array_values(array_unique([...($place->curated_fields ?? []), 'description']));
            $place->save();
        }
        if ($written && ! $this->option('dry-run')) {
            $catalog->invalidate();
        }
        $this->info(($this->option('dry-run') ? 'Would write ' : 'Wrote ').$written.' descriptions; '.$skipped.' left as they were.');

        return self::SUCCESS;
    }
}
