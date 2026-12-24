<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use Database\Seeders\InterestTagSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LinkAttractionInterestsTest extends TestCase
{
    use RefreshDatabase;

    private function attraction(string $name, string $category, array $extra = []): Attraction
    {
        $destination = Destination::first() ?? Destination::forceCreate(['name' => 'Pokhara', 'slug' => 'pokhara',
            'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true, 'latitude' => 28.2096, 'longitude' => 83.9856]);
        $group = AttractionCategory::firstOrCreate(['slug' => $category], ['name' => $category, 'is_active' => true]);

        return Attraction::forceCreate($extra + ['name' => $name, 'slug' => Str::slug($name), 'category_id' => $group->id,
            'destination_id' => $destination->id, 'place_type' => 'attraction', 'latitude' => 28.21, 'longitude' => 83.98, 'is_active' => true]);
    }

    private function weights(Attraction $place): array
    {
        return $place->tags()->get()->mapWithKeys(fn ($tag) => [$tag->slug => (float) $tag->pivot->weight])->sortKeys()->all();
    }

    public function test_links_by_category_and_name_without_touching_existing_choices(): void
    {
        $this->seed(InterestTagSeeder::class);
        $temple = $this->attraction('Bindhyabasini Temple', 'temple');
        $falls = $this->attraction('Davis Falls', 'cave');
        $market = $this->attraction('Asan', 'heritage');
        $reviewed = $this->attraction('Reviewed Temple', 'temple', ['curated_fields' => ['tags']]);
        $unknown = $this->attraction('Something Else', 'unknown');
        $temple->tags()->attach(InterestTag::where('slug', 'spiritual-pilgrimage')->value('id'), ['weight' => 0.2]);

        $this->artisan('catalog:link-interests', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(1, DB::table('attraction_tags')->count());

        $this->artisan('catalog:link-interests')->assertSuccessful();
        $count = DB::table('attraction_tags')->count();
        $this->artisan('catalog:link-interests')->expectsOutputToContain('Added 0 links')->assertSuccessful();
        $this->assertSame($count, DB::table('attraction_tags')->count());

        $this->assertSame(['cultural-heritage' => 0.6, 'spiritual-pilgrimage' => 0.2], $this->weights($temple));
        $this->assertSame(['nature-and-scenery' => 0.9, 'photography' => 0.5], $this->weights($falls));
        $this->assertSame(0.9, $this->weights($market)['shopping-and-local-markets']);
        $this->assertSame([], $this->weights($reviewed));
        $this->assertSame([], $this->weights($unknown));
    }
}
