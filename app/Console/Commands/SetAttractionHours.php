<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Services\Geographic\GeographicCatalogService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies the opening hours in database/data and marks guessed hours as unknown. Hours that an
 * administrator entered for any other attraction are left alone.
 */
class SetAttractionHours extends Command
{
    protected $signature = 'catalog:set-opening-hours {--dry-run : Show what would change and write nothing}';

    protected $description = 'Set sourced opening hours and clear guessed hours';

    public function handle(GeographicCatalogService $catalog): int
    {
        $listed = [];
        $set = $cleared = 0;
        $dryRun = (bool) $this->option('dry-run');

        DB::transaction(function () use (&$listed, &$set, &$cleared, $dryRun) {
            foreach (require database_path('data/attraction_hours.php') as $id => $entry) {
                $place = Attraction::find($id);
                // Ids differ between databases, so the name has to match too.
                if ($place?->name !== $entry['name']) {
                    $matches = Attraction::where('name', $entry['name'])->limit(2)->get();
                    $place = $matches->count() === 1 ? $matches->first() : null;
                }
                if (! $place) {
                    $this->warn("Not found: {$entry['name']}");

                    continue;
                }
                $listed[] = $place->id;
                $set++;
                if ($dryRun) {
                    continue;
                }
                $place->weeklyHours()->delete();
                $closed = $entry['closed'] ?? [];
                $place->weeklyHours()->createMany(array_map(function (int $day) use ($entry, $closed) {
                    $shut = in_array($day, $closed, true);

                    return [
                        'day_of_week' => $day, 'opens_at' => $shut ? null : $entry['opens'], 'closes_at' => $shut ? null : $entry['closes'],
                        'is_all_day' => ! $shut && $entry['opens'] === null, 'is_closed' => $shut, 'closes_next_day' => false, 'interval_order' => 0,
                    ];
                }, range(0, 6)));
                $text = "{$entry['opens']}–{$entry['closes']}";
                $text = match (true) {
                    $entry['opens'] === null => 'Open 24 hours',
                    $closed !== [] => $text.', closed '.implode(' and ', array_map(fn (int $day) => Carbon::getDays()[$day], $closed)),
                    default => "Daily {$text}",
                };
                $this->store($place, [
                    'opening_hours' => $entry['confirmed'] ? $text : "{$text} (check before you go)",
                    'hours_status' => 'reviewed', 'hours_timezone' => 'Asia/Kathmandu',
                    'hours_source_notes' => $entry['basis'], 'hours_verified_at' => now()->toDateString(),
                ]);
            }

            // Earlier guesses: demo schedules and "open at any time" based only on the type of place.
            Attraction::where(fn ($query) => $query->where('hours_source_notes', 'like', 'Demo assumption%')
                ->orWhere('hours_source_notes', 'like', 'Based on the type of place%'))->whereNotIn('id', $listed)
                ->get()->each(function (Attraction $place) use (&$cleared, $dryRun) {
                    $cleared++;
                    if ($dryRun) {
                        return;
                    }
                    $place->weeklyHours()->delete();
                    $this->store($place, [
                        'opening_hours' => null, 'hours_status' => 'unknown',
                        'hours_source_notes' => null, 'hours_verified_at' => null,
                    ]);
                });
        });

        if (! $dryRun) {
            $catalog->invalidate();
        }
        $this->info(($dryRun ? 'Would set ' : 'Set ')."hours for {$set} attractions; {$cleared} guessed schedules marked unknown.");

        return self::SUCCESS;
    }

    /** Curated fields are not overwritten by later imports. */
    private function store(Attraction $place, array $values): void
    {
        $place->fill($values);
        $place->curated_fields = array_values(array_unique([...($place->curated_fields ?? []), ...array_keys($values), 'weekly_hours']));
        $place->save();
    }
}
