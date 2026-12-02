<?php

namespace Tests\Support;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

trait PlanningUpgradeAssertions
{
    private function assertPlanningUpgrade(string $connection): void
    {
        $file = database_path('migrations/2026_12_02_104758_extend_reviewed_catalog_planning_metadata.php');
        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => $path !== $file));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => $connection, '--path' => $baseline, '--realpath' => true, '--force' => true]), Artisan::output());
        $destination = Destination::create(['name' => 'Legacy fixture', 'slug' => 'legacy-fixture', 'destination_type' => 'city']);
        $category = AttractionCategory::create(['name' => 'Legacy category', 'slug' => 'legacy']);
        $tag = InterestTag::create(['name' => 'Legacy interest', 'slug' => 'legacy']);
        $user = User::factory()->create();
        $attraction = Attraction::create(['destination_id' => $destination->id, 'category_id' => $category->id, 'name' => 'Legacy attraction', 'slug' => 'legacy', 'place_type' => 'attraction', 'osm_type' => 'node', 'osm_id' => 989, 'opening_hours' => 'Legacy source expression', 'description' => 'Curated existing description', 'curated_fields' => ['description']]);
        DB::table('attraction_tags')->insert(['attraction_id' => $attraction->id, 'tag_id' => $tag->id]);
        DB::table('attraction_opening_hours')->insert(['attraction_id' => $attraction->id, 'day_of_week' => 1, 'opens_at' => '22:00', 'closes_at' => '02:00']);
        DB::table('attraction_date_exceptions')->insert(['attraction_id' => $attraction->id, 'exception_date' => '2026-12-25', 'is_closed' => true, 'reason' => 'Legacy closure']);
        $attraction->savedBy()->attach($user->id, ['created_at' => now()]);
        $before = $attraction->fresh()->getAttributes();
        $this->assertSame(0, Artisan::call('migrate', ['--database' => $connection, '--force' => true]), Artisan::output());
        $fresh = $attraction->fresh();
        $this->assertSame($before, Arr::only($fresh->getAttributes(), array_keys($before)));
        $this->assertNull($fresh->entrance_fee);
        $this->assertSame('unknown', $fresh->hours_status);
        $this->assertNull($fresh->tags()->firstOrFail()->pivot->weight);
        $this->assertSame(1, $fresh->savedBy()->count());
        $this->assertSame('22:00', substr($fresh->weeklyHours()->firstOrFail()->opens_at, 0, 5));
        $this->assertFalse($fresh->weeklyHours()->firstOrFail()->closes_next_day);
        $extra = $fresh->weeklyHours()->create(['day_of_week' => 1, 'interval_order' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00']);
        $fresh->dateExceptions()->create(['exception_date' => '2026-12-25', 'interval_order' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00']);
        $this->assertSame(2, $fresh->weeklyHours()->count());
        $this->assertSame(2, $fresh->dateExceptions()->count());
        $migration = require $file;
        try {
            $migration->down();
            $this->fail('A lossy rollback was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('without losing data', $exception->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('attractions', 'fee_basis'));
        $extra->delete();
        $fresh->dateExceptions()->where('interval_order', 1)->delete();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('attractions', 'fee_basis'));
        $this->assertSame('Legacy source expression', $fresh->fresh()->opening_hours);
        $this->assertDatabaseHas('attraction_tags', ['attraction_id' => $attraction->id, 'tag_id' => $tag->id]);
        $migration->up();
        $this->assertSame('unknown', $attraction->fresh()->hours_status);
    }
}
